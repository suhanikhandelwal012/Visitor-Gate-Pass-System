<?php
/**
 * Contact Us Page
 * Processes inquiries with client-side + server-side validation and MySQL persistence.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$errors = [];
$successMessage = '';
$formData = [
    'name' => '',
    'email' => '',
    'subject' => '',
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $formData['name'] = trim((string) ($_POST['name'] ?? ''));
        $formData['email'] = trim((string) ($_POST['email'] ?? ''));
        $formData['subject'] = trim((string) ($_POST['subject'] ?? ''));
        $formData['message'] = trim((string) ($_POST['message'] ?? ''));

        if ($formData['name'] === '' || strlen($formData['name']) < 2) {
            $errors[] = 'Please enter your full name (at least 2 characters).';
        }
        if (!is_valid_email($formData['email'])) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($formData['subject'] === '' || strlen($formData['subject']) < 3) {
            $errors[] = 'Please enter a subject (at least 3 characters).';
        }
        if ($formData['message'] === '' || strlen($formData['message']) < 10) {
            $errors[] = 'Please enter a message of at least 10 characters.';
        }

        if (empty($errors)) {
            $conn = get_db_connection();
            $stmt = $conn->prepare(
                "INSERT INTO `contact_messages` (`name`, `email`, `subject`, `message`) VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param('ssss', $formData['name'], $formData['email'], $formData['subject'], $formData['message']);
            $stmt->execute();
            $stmt->close();

            $successMessage = 'Thank you, ' . $formData['name'] . '. Your message has been received by the Security & Administration Desk.';
            $formData = ['name' => '', 'email' => '', 'subject' => '', 'message' => ''];
        }
    }
}

$pageTitle = 'Contact Us';
$layoutMode = 'public';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <h1>Contact Us</h1>
        <p>Get in touch with the Campus Security Desk, Reception, or System Administrator.</p>
    </div>
</section>

<section class="section-block">
    <div class="container grid-2">
        <div class="card">
            <h2 style="margin-top:0; color:var(--navy-800);">Send an Inquiry</h2>
            <p class="text-muted">Need help with a visit request, gate pass verification, or staff account? Send us a message below.</p>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success"><?= e($successMessage) ?></div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="" data-validate novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="name">Your Name <span class="req">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($formData['name']) ?>" data-min-length="2" required>
                    <span class="field-error"></span>
                </div>

                <div class="form-group">
                    <label for="email">Email Address <span class="req">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= e($formData['email']) ?>" required>
                    <span class="field-error"></span>
                </div>

                <div class="form-group">
                    <label for="subject">Subject <span class="req">*</span></label>
                    <input type="text" id="subject" name="subject" class="form-control" value="<?= e($formData['subject']) ?>" data-min-length="3" required>
                    <span class="field-error"></span>
                </div>

                <div class="form-group">
                    <label for="message">Message <span class="req">*</span></label>
                    <textarea id="message" name="message" rows="5" class="form-control" data-min-length="10" required><?= e($formData['message']) ?></textarea>
                    <span class="field-error"></span>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Send Message</button>
            </form>
        </div>

        <div style="display:flex; flex-direction:column; gap:20px;">
            <div class="card">
                <h2 style="margin-top:0; color:var(--navy-800);">Institutional Security Desk</h2>
                <p><strong>Organization:</strong><br><?= e(INSTITUTION_NAME) ?></p>
                <p><strong>Location:</strong><br>Main Gate Security Control Room, Administrative Block A</p>
                <p><strong>Helpline Phone:</strong><br>+91 20 2555 0190 / +91 20 2555 0191</p>
                <p><strong>Email:</strong><br>security-desk@vgps.edu</p>
                <p class="mb-0"><strong>Visiting Hours:</strong><br>Monday to Saturday, 08:30 AM &ndash; 06:30 PM</p>
            </div>

            <div class="card">
                <h3 style="margin-top:0; color:var(--navy-800);">Visitor Guidelines</h3>
                <ul class="mb-0">
                    <li>Carry a valid government or institutional photo ID at check-in.</li>
                    <li>Pre-register online at least 2 hours prior to arrival when possible.</li>
                    <li>Display your printed or digital Gate Pass while inside the campus.</li>
                    <li>Ensure security logs your check-out before departing the premises.</li>
                </ul>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
