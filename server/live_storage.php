<?php
// OMVManager.php
// server/live_storage.php
require_once __DIR__ . '/env.php';

if (!class_exists('OMV_SMB_Manager')) {
    class OMV_SMB_Manager {
        // HARDENED: credentials now come from .env, with fallbacks to the
        // previous hardcoded values so nothing breaks before .env is set up.
        // Once .env is confirmed working, blank out these fallbacks.
        private $host;
        private $user;
        private $pass;
        private $share;

        public function __construct() {
            $this->host  = env('SMB_HOST', '103.104.219.3');
            $this->user  = env('SMB_USER', 'travhub');
            $this->pass  = env('SMB_PASSWORD', 'travhub@2025');
            $this->share = env('SMB_SHARE', 'travhub');
        }
        
        public function create_folder($folder_name) {
            // (2026-12-23, SMB path restructure) smbclient's mkdir is NOT
            // recursive — confirmed on dev server: creating "a/b/c" in one
            // shot when "a" doesn't exist yet fails with
            // NT_STATUS_OBJECT_PATH_NOT_FOUND. So we walk the path one
            // segment at a time and mkdir each level. When a level already
            // exists, smbclient returns NT_STATUS_OBJECT_NAME_COLLISION
            // (confirmed on dev server) — we treat that as success and move
            // on to the next segment. This means callers no longer need to
            // manually pre-create parent folders (e.g. "admin_travhub").
            $parts = array_filter(explode('/', trim($folder_name, '/')), fn($p) => $p !== '');
            $pathSoFar = '';

            foreach ($parts as $part) {
                $pathSoFar = $pathSoFar === '' ? $part : $pathSoFar . '/' . $part;
                $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'mkdir \"$pathSoFar\"' 2>&1";
                exec($cmd, $output, $return_var);
                $outputText = implode(' ', $output);

                // (2026-12-30, Issue #7 reopened) smbclient's own shell exit
                // code ($return_var) is NOT reliable — it comes back 0 even
                // when the batch command actually failed (e.g. connection
                // timeout, path-not-found). Confirmed on dev server: a
                // connect failure reports RC=0 with "do_connect ... FAILED"
                // text in output. So we no longer trust $return_var alone —
                // any NT_STATUS_* (other than NAME_COLLISION, which just
                // means "already exists") or a connection failure in the
                // output text is treated as a real error too.
                $isNameCollision = stripos($outputText, 'NT_STATUS_OBJECT_NAME_COLLISION') !== false;
                $hasOtherNtStatusError = preg_match('/NT_STATUS_(?!OBJECT_NAME_COLLISION)\w+/i', $outputText) === 1;
                $hasConnectFailure = stripos($outputText, 'do_connect') !== false
                    || stripos($outputText, 'Connection to') !== false
                    || stripos($outputText, 'session setup failed') !== false;

                if (($return_var !== 0 && !$isNameCollision) || $hasOtherNtStatusError || $hasConnectFailure) {
                    return "Error: " . $outputText;
                }
                $output = [];
            }

            return true;
        }
        
        public function paste_file($local_file, $remote_path) {
            if (!file_exists($local_file)) {
                return "Error: Local file '$local_file' not found.";
            }
            $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'put \"$local_file\" \"$remote_path\"' 2>&1";
            exec($cmd, $output, $return_var);
            return ($return_var === 0) ? true : "Error: " . implode(" ", $output);
        }
        
        public function rename_item($old_path, $new_path) {
            $old = escapeshellarg($old_path);
            $new = escapeshellarg($new_path);
            $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'rename $old $new' 2>&1";
            exec($cmd, $output, $return_var);
            return ($return_var === 0) ? true : implode(" ", $output);
        }
        
        public function delete_file($remote_path) {
            $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'del \"{$remote_path}\"' 2>&1";
            exec($cmd, $output, $return_var);
            return ($return_var === 0);
        }
        
        // ✅ নতুন মেথড: SMB তে ফাইল/ফোল্ডার কপি করা
        public function copy_item($source_path, $target_path) {
            // প্রথমে সোর্স ফাইলটি টেম্প লোকেশন এ ডাউনলোড করি
            $temp_local = tempnam(sys_get_temp_dir(), 'smb_copy_');
            
            // সোর্স ফাইল ডাউনলোড
            $download_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'get \"$source_path\" \"$temp_local\"' 2>&1";
            exec($download_cmd, $output, $return_var);
            
            if ($return_var !== 0) {
                unlink($temp_local);
                return "Error downloading source: " . implode(" ", $output);
            }
            
            // টার্গেট লোকেশনে আপলোড
            $upload_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'put \"$temp_local\" \"$target_path\"' 2>&1";
            exec($upload_cmd, $output, $return_var);
            
            // টেম্প ফাইল ডিলিট
            unlink($temp_local);
            
            return ($return_var === 0) ? true : "Error uploading to target: " . implode(" ", $output);
        }
        
        // ✅ নতুন মেথড: SMB তে ফোল্ডার রিকার্সিভ কপি করা
        public function copy_directory($source_dir, $target_dir) {
            // প্রথমে টার্গেট ফোল্ডার তৈরি করি
            $mkdir_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'mkdir \"$target_dir\"' 2>&1";
            exec($mkdir_cmd, $output, $return_var);
            
            // সোর্স ফোল্ডারের সব কন্টেন্ট লিস্ট করি
            $list_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'ls \"$source_dir\"' 2>&1";
            exec($list_cmd, $list_output, $list_return);
            
            $success = true;
            foreach ($list_output as $line) {
                // লাইন থেকে ফাইল/ফোল্ডারের নাম পার্স করুন (আপনার smbclient আউটপুট ফরম্যাট অনুযায়ী)
                if (preg_match('/^\s+(.+?)\s+[DA]/', $line, $matches)) {
                    $item = trim($matches[1]);
                    if ($item === '.' || $item === '..') continue;
                    
                    $source_item = $source_dir . '/' . $item;
                    $target_item = $target_dir . '/' . $item;
                    
                    // চেক করুন এটি ডিরেক্টরি কিনা (D flag থেকে)
                    if (strpos($line, 'D') !== false) {
                        // রিকার্সিভ কপি
                        $result = $this->copy_directory($source_item, $target_item);
                    } else {
                        // ফাইল কপি
                        $result = $this->copy_item($source_item, $target_item);
                    }
                    
                    if ($result !== true) {
                        $success = false;
                    }
                }
            }
            
            return $success ? true : "Some items failed to copy";
        }
        
        // ✅ নতুন মেথড: SMB তে ফাইল/ফোল্ডার মুভ করা (কপি + ডিলিট)
        public function move_item($source_path, $target_path) {
            // প্রথমে কপি করি
            $copy_result = $this->copy_item($source_path, $target_path);
            
            if ($copy_result !== true) {
                return "Copy failed: " . $copy_result;
            }
            
            // কপি সফল হলে সোর্স ডিলিট করি
            $delete_result = $this->delete_file($source_path);
            
            if (!$delete_result) {
                return "Copy succeeded but delete failed for source";
            }
            
            return true;
        }
        
        // ✅ নতুন মেথড: SMB তে ফোল্ডার মুভ করা
        public function move_directory($source_dir, $target_dir) {
            // ডিরেক্টরি কপি
            $copy_result = $this->copy_directory($source_dir, $target_dir);
            
            if ($copy_result !== true) {
                return "Copy failed: " . $copy_result;
            }
            
            // ডিরেক্টরি ডিলিট (রিকার্সিভ)
            $delete_result = $this->delete_directory($source_dir);
            
            if ($delete_result !== true) {
                return "Copy succeeded but delete failed: " . $delete_result;
            }
            
            return true;
        }
        
        // ✅ নতুন মেথড: SMB তে ডিরেক্টরি রিকার্সিভ ডিলিট
        public function delete_directory($remote_dir) {
            // Use path/* to list CONTENTS (ls "path" lists parent, not contents)
            $list_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'ls \"{$remote_dir}/*\"' 2>&1";
            exec($list_cmd, $list_output, $list_return);

            foreach ($list_output as $line) {
                if (!preg_match('/^  (.+?)\s{2,}([DANHS])\s+(\d+)/', $line, $m)) continue;
                $item = trim($m[1]);
                if ($item === '.' || $item === '..') continue;

                $full_path = $remote_dir . '/' . $item;

                if ($m[2] === 'D') {
                    $this->delete_directory($full_path);
                } else {
                    $del_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'del \"{$full_path}\"' 2>&1";
                    exec($del_cmd);
                }
            }

            // Delete now-empty directory
            $rmdir_cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'rmdir \"{$remote_dir}\"' 2>&1";
            exec($rmdir_cmd, $output, $return_var);

            return ($return_var === 0) ? true : 'Failed: ' . implode(' ', $output);
        }
        
        /**
        * Get file contents from SMB share
         */
        public function get_file_contents($remote_path) {
            // Create a temporary file
            $tempFile = tempnam(sys_get_temp_dir(), 'smb_');
            
            // Use smbclient to get the file
            $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'get \"{$remote_path}\" \"{$tempFile}\"' 2>&1";
            exec($cmd, $output, $return_var);
            
            if ($return_var === 0 && file_exists($tempFile) && filesize($tempFile) > 0) {
                $content = file_get_contents($tempFile);
                unlink($tempFile); // Clean up temp file
                return $content;
            }
            
            // Clean up temp file if it exists
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
            
            return false;
        }
        
        public function get_file($remote_path, $local_path) {
            $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'get \"{$remote_path}\" \"{$local_path}\"' 2>&1";
            exec($cmd, $output, $return_var);
            return ($return_var === 0);
        }

        public function list_directory(string $remote_dir): array {
            // smbclient ls "path/*" lists contents of path
            // Note: trailing slash causes NT_STATUS_NO_SUCH_FILE on this server
            $listPath = rtrim($remote_dir, '/') . '/*';
            $cmd = "smbclient //{$this->host}/{$this->share} -U {$this->user}%{$this->pass} -c 'ls \"{$listPath}\"' 2>&1";
            exec($cmd, $output);
            $items = [];
            foreach ($output as $line) {
                if (!preg_match('/^  (.+?)\s{2,}([DANHS])\s+(\d+)/', $line, $m)) continue;
                $name = trim($m[1]);
                if ($name === '.' || $name === '..') continue;
                $items[] = [
                    'name'      => $name,
                    'type'      => $m[2] === 'D' ? 'folder' : 'file',
                    'sizeBytes' => (int)$m[3],
                ];
            }
            return $items;
        }
    }
}

if (!function_exists('ensureUniqueSmbTargetName')) {
    /**
     * ensureUniqueSmbTargetName — (2026-12-23, Issue #14/#15 fix) shared helper
     * for rename-document.php and move-document.php. rename/move এর আগে target
     * folder-এ ওই নামের file আগে থেকেই আছে কিনা check করে, থাকলে short random
     * suffix যোগ করে unique নাম বানায় — নাহলে অন্য document-এর file নিঃশব্দে
     * overwrite হয়ে যেতে পারতো (doc_store.php-এর Issue #9 fix-এর একই pattern)।
     * Fail-open: list_directory() ব্যর্থ হলে original নামেই এগোয়।
     * $excludeName দিয়ে current filename বাদ দেওয়া যায় (rename নিজের পুরনো নামকে
     * collision হিসেবে না ধরতে — যদিও rename এর ক্ষেত্রে target folder same হলেও
     * old filename সাধারণত আলাদা থাকে, এটা শুধু অতিরিক্ত safety)।
     */
    function ensureUniqueSmbTargetName(OMV_SMB_Manager $omv, string $cloudFolderPath, string $fileName, ?string $excludeName = null): string
    {
        try {
            $existing = $omv->list_directory($cloudFolderPath);
            $existingNames = array_map(
                fn($f) => is_array($f) ? ($f['name'] ?? '') : (string)$f,
                $existing ?: []
            );
            if ($excludeName !== null) {
                $existingNames = array_filter($existingNames, fn($n) => $n !== $excludeName);
            }
            if (in_array($fileName, $existingNames, true)) {
                $ext  = pathinfo($fileName, PATHINFO_EXTENSION);
                $stem = pathinfo($fileName, PATHINFO_FILENAME);
                $fileName = $stem . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . ($ext ? ".{$ext}" : '');
            }
        } catch (Throwable $e) {
            // list_directory ব্যর্থ হলে original নামেই এগোও (fail-open)
        }
        return $fileName;
    }
}