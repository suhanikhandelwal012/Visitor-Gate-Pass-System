<?php
/**
 * Shared HTML Document Footer
 * Visitor Gate Pass System
 */

declare(strict_types=1);

$layoutMode = $layoutMode ?? 'public';
?>
<?php if ($layoutMode === 'dashboard' && is_logged_in()): ?>
            </main>
        </div>
    </div>
<?php else: ?>
    </main>
    <footer class="site-footer no-print">
        <div class="container footer-grid">
            <div class="footer-col">
                <div class="footer-brand">
                    <span class="brand-mark">VGPS</span>
                    <strong><?= e(APP_NAME) ?></strong>
                </div>
                <p>A secure, paperless institutional portal for managing visitor entry requests, host approvals, digital gate passes, and security check-in/check-out logs.</p>
            </div>
            <div class="footer-col">
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="<?= e(base_url('index.php')) ?>">Home</a></li>
                    <li><a href="<?= e(base_url('visitor_entry.php')) ?>">Request a Visit</a></li>
                    <li><a href="<?= e(base_url('about.php')) ?>">About Us</a></li>
                    <li><a href="<?= e(base_url('contact.php')) ?>">Contact Us</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Portal Access</h4>
                <ul>
                    <li><a href="<?= e(base_url('login.php')) ?>">Staff &amp; Security Login</a></li>
                    <li><a href="<?= e(base_url('register.php')) ?>">Employee Registration</a></li>
                    <li><a href="<?= e(base_url('visitor_entry.php#track-request')) ?>">Track Visit Status</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Security Office Contact</h4>
                <p>Main Gate Reception, Block A<br><?= e(INSTITUTION_NAME) ?></p>
                <p>Phone: +91 20 2555 0190<br>Email: security-desk@vgps.edu<br>Hours: Mon&ndash;Sat, 08:00 AM &ndash; 07:00 PM</p>
            </div>
        </div>
        <div class="footer-bottom">
            <div class="container">
                <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</span>
                <span>Built with HTML5, CSS3, JavaScript, PHP &amp; MySQL</span>
            </div>
        </div>
    </footer>
<?php endif; ?>

<script src="<?= e(base_url('assets/js/script.js')) ?>"></script>
</body>
</html>
