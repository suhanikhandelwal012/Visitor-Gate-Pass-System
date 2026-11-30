<?php
/**
 * About Us Page
 * Visitor Gate Pass System
 */

declare(strict_types=1);

$pageTitle = 'About Us';
$layoutMode = 'public';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <h1>About Visitor Gate Pass System</h1>
        <p>Modernizing institutional campus security with verifiable, accountable digital visitor management.</p>
    </div>
</section>

<section class="section-block">
    <div class="container">
        <div class="grid-2">
            <div class="card">
                <h2 style="margin-top:0; color:var(--navy-800);">Purpose of the System</h2>
                <p>
                    Traditional paper-based visitor registers at college and organizational gates are slow, hard to audit, and offer no prior host verification.
                    The <strong>Visitor Gate Pass System (VGPS)</strong> replaces manual logbooks with a structured, database-backed digital workflow.
                </p>
                <p class="mb-0">
                    Every external visitor request is linked to an internal host, verified before entry, issued a unique printable pass upon approval, and tracked accurately from check-in to check-out.
                </p>
            </div>

            <div class="card">
                <h2 style="margin-top:0; color:var(--navy-800);">Visitor Security &amp; Pass Integrity</h2>
                <p>
                    Security is built into every stage of the lifecycle:
                </p>
                <ul class="mb-0">
                    <li><strong>Zero Unapproved Passes:</strong> Gate passes are strictly generated only after an authorized Employee or Administrator approves the request.</li>
                    <li><strong>Role-Based Access Control:</strong> Administrators, Employees, and Security Personnel access dedicated dashboards limited to their responsibilities.</li>
                    <li><strong>Audit Trail:</strong> Every approval decision records the approver's identity, remarks, and timestamp; every entry/exit records the handling security officer.</li>
                </ul>
            </div>
        </div>

        <div class="card mt-lg">
            <h2 style="margin-top:0; color:var(--navy-800);">How the Four Modules Work Together</h2>
            <div class="workflow-grid mt-md">
                <div class="step-card">
                    <span class="step-number">1</span>
                    <h3>Visitor Entry</h3>
                    <p>Guests or staff submit visit details, host selection, expected timings, and optional ID proof to receive a Pending reference code.</p>
                </div>
                <div class="step-card">
                    <span class="step-number">2</span>
                    <h3>Approvals</h3>
                    <p>Hosts and admins inspect complete visitor details and approve or reject the request with mandatory/optional remarks.</p>
                </div>
                <div class="step-card">
                    <span class="step-number">3</span>
                    <h3>Digital Gate Pass</h3>
                    <p>Approved visits generate a uniquely numbered Gate Pass showing schedule, host, department, and print-ready formatting.</p>
                </div>
                <div class="step-card">
                    <span class="step-number">4</span>
                    <h3>Visitor Log</h3>
                    <p>Main gate security verifies the pass number, logs exact entry and exit timestamps, and prevents duplicate check-in/out.</p>
                </div>
            </div>
        </div>

        <div class="card mt-lg" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
            <div>
                <h3 style="margin:0 0 4px; color:var(--navy-800);">Have Questions or Need Assistance?</h3>
                <p class="text-muted mb-0">Reach out to our Campus Security Desk or Administration team directly.</p>
            </div>
            <div class="form-actions" style="margin-top:0;">
                <a href="<?= e(base_url('contact.php')) ?>" class="btn btn-primary">Contact Us</a>
                <a href="<?= e(base_url('visitor_entry.php')) ?>" class="btn btn-teal">Request a Visit</a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
