<?php
/**
 * Home Page - Institutional Visitor Portal Landing Page
 * Visitor Gate Pass System
 */

declare(strict_types=1);

$pageTitle = 'Home';
$layoutMode = 'public';
require_once __DIR__ . '/includes/header.php';

$activeUser = current_user();
?>

<section class="hero-section">
    <div class="container hero-grid">
        <div class="hero-content">
            <span class="hero-eyebrow">Digital Campus &amp; Enterprise Security</span>
            <h1>Streamlined Visitor Gate Pass &amp; Entry Management</h1>
            <p>
                Digitize visitor registration, host approval workflows, printable gate passes, and
                real-time security check-in/check-out logs across <?= e(INSTITUTION_NAME) ?>.
            </p>
            <div class="hero-actions">
                <a href="<?= e(base_url('visitor_entry.php')) ?>" class="btn btn-teal btn-lg">Request a Visit</a>
                <?php if ($activeUser): ?>
                    <a href="<?= e(base_url(dashboard_path_for_role($activeUser['role']))) ?>" class="btn btn-outline-light btn-lg">Open Dashboard</a>
                <?php else: ?>
                    <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-light btn-lg">Staff &amp; Security Login</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="hero-panel">
            <h3>Why Digital Gate Passes?</h3>
            <ul class="hero-checklist">
                <li>
                    <span class="check-dot">&#10003;</span>
                    <span><strong>Pre-Verified Visits:</strong> Visitors submit details online before arriving at the main gate.</span>
                </li>
                <li>
                    <span class="check-dot">&#10003;</span>
                    <span><strong>Host Accountability:</strong> Employees and administrators review and approve every request with remarks.</span>
                </li>
                <li>
                    <span class="check-dot">&#10003;</span>
                    <span><strong>Tamper-Resistant Passes:</strong> Unique pass numbers issued strictly after official approval.</span>
                </li>
                <li>
                    <span class="check-dot">&#10003;</span>
                    <span><strong>Live Campus Occupancy:</strong> Security logs track exact entry and exit timestamps in real time.</span>
                </li>
            </ul>
        </div>
    </div>
</section>

<section class="section-block">
    <div class="container">
        <div class="section-heading">
            <h2>Core System Modules</h2>
            <p>Four integrated modules connecting visitors, institutional staff, administrators, and campus security.</p>
        </div>

        <div class="features-grid">
            <article class="feature-card">
                <div class="feature-icon">01</div>
                <h3>Visitor Entry</h3>
                <p>Online request form capturing visitor contact details, host employee, department, purpose, and scheduled timings with unique reference IDs.</p>
            </article>

            <article class="feature-card">
                <div class="feature-icon">02</div>
                <h3>Approval Management</h3>
                <p>Dedicated review queues for hosts and administrators to approve or reject requests with recorded timestamps and decision remarks.</p>
            </article>

            <article class="feature-card">
                <div class="feature-icon">03</div>
                <h3>Digital Gate Pass</h3>
                <p>Automatic generation of printable, unique gate passes strictly for approved requests, showing pass validity and visit schedule.</p>
            </article>

            <article class="feature-card">
                <div class="feature-icon">04</div>
                <h3>Visitor Log</h3>
                <p>Security gate console to verify passes, record actual check-in and check-out timestamps, and monitor visitors currently inside.</p>
            </article>
        </div>
    </div>
</section>

<section class="section-block section-alt">
    <div class="container">
        <div class="section-heading">
            <h2>How It Works</h2>
            <p>A clear four-step workflow from visit request to safe campus departure.</p>
        </div>

        <div class="workflow-grid">
            <div class="step-card">
                <span class="step-number">1</span>
                <h3>Submit Request</h3>
                <p>Visitor or host fills out the Visitor Entry form and receives a unique Reference ID in Pending state.</p>
            </div>
            <div class="step-card">
                <span class="step-number">2</span>
                <h3>Host / Admin Approval</h3>
                <p>The designated employee or administrator reviews visitor details and approves or rejects the request.</p>
            </div>
            <div class="step-card">
                <span class="step-number">3</span>
                <h3>Generate Gate Pass</h3>
                <p>Approved visits receive a unique digital Gate Pass number ready for verification and printing.</p>
            </div>
            <div class="step-card">
                <span class="step-number">4</span>
                <h3>Gate Check-In &amp; Out</h3>
                <p>Security personnel verify the pass at entry, log actual arrival, and record departure at check-out.</p>
            </div>
        </div>
    </div>
</section>

<section class="section-block">
    <div class="container">
        <div class="card grid-2" style="align-items: center;">
            <div>
                <h2 style="margin-top:0; color: var(--navy-800);">Planning a Campus Visit or Staff Onboarding?</h2>
                <p class="text-muted mb-0">
                    Submit your entry request online to save time at the security desk, or register an employee account to start managing visitor approvals.
                </p>
            </div>
            <div class="form-actions" style="justify-content: flex-end;">
                <a href="<?= e(base_url('visitor_entry.php')) ?>" class="btn btn-primary">Submit Visitor Request</a>
                <a href="<?= e(base_url('register.php')) ?>" class="btn btn-outline">Employee Registration</a>
                <a href="<?= e(base_url('contact.php')) ?>" class="btn btn-outline">Contact Security Desk</a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
