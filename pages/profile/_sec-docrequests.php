            <!-- ═══════════════════════════════════════════════
                 SECTION: Document Requests (F1)
            ════════════════════════════════════════════════ -->
            <div id="mpsec-docrequests" class="mp-section" style="display:none">
                <div class="bg-white rounded-2xl shadow p-5">
                    <?php
                    // document-requests-widget.php expects $myId (session user id)
                    // and $API_BASE (absolute base URL, no trailing slash) -- both
                    // are already set up by profile/_init.php as $myEmpId/$API_BASE.
                    $myId = $myEmpId;
                    include __DIR__ . '/../document-requests-widget.php';
                    ?>
                </div>
            </div>

