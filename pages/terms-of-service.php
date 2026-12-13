<?php
$pageTitle = 'Terms of Service';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <link rel="stylesheet" href="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/css/tailwind.min.css?v=1" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <title><?= htmlspecialchars($pageTitle); ?> - Youth Profiling System</title>
    <style>
        .skeleton-pulse {
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            animation: skeleton-shimmer 1.4s ease-in-out infinite;
            display: block;
        }

        @keyframes skeleton-shimmer {
            0% {
                background-position: 200% 0
            }

            100% {
                background-position: -200% 0
            }
        }
    </style>
</head>

<body class="bg-slate-50 text-slate-900 font-['Inter']">
    <div id="skeleton-loader-tos" style="padding:4rem 2rem;max-width:56rem;margin:0 auto">
        <div class="skeleton-pulse" style="height:1rem;width:30%;margin-bottom:1rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:2.5rem;width:60%;margin-bottom:1rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:1rem;width:25%;margin-bottom:2rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:1rem;width:80%;margin-bottom:.5rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:1rem;width:70%;border-radius:6px"></div>
    </div>
    <div id="real-content-tos" style="display:none">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-5"><a href="../index.php" class="flex items-center gap-3 font-bold text-blue-900"><img src="../assets/images/logo.svg" alt="Panaon KK logo" class="h-10 w-10 object-contain">Youth Profiling System</a><a href="../index.php" class="text-sm font-semibold text-blue-900 hover:text-blue-700">Back to Home</a></div>
        </header>
        <main class="mx-auto max-w-4xl px-6 py-16">
            <p class="mb-3 text-sm font-bold uppercase tracking-[0.2em] text-blue-700">Using the platform</p>
            <h1 class="mb-4 text-4xl font-extrabold tracking-tight">Terms of Service</h1>
            <p class="mb-10 text-sm text-slate-500">Last updated: December 13, 2026</p>
            <div class="space-y-8 leading-7 text-slate-600">
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Scope and eligibility</h2>
                    <p>These Terms govern use of the Panaon Youth Portal. Eligibility for registration does not guarantee identity verification, approval, employment, training enrollment, a scholarship, or a match. Youth under 18 must have appropriate parent or guardian acknowledgment where required.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Acceptable use</h2>
                    <p>Use the portal honestly and only for lawful youth-development, education, training, employment, and community purposes. Provide accurate information, keep account credentials private, report unauthorized access, and do not impersonate another person, bypass approvals, upload malicious files, harass users, or scrape or misuse records.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Provider responsibilities</h2>
                    <p>PESO, TESDA, LYDO, employers, and training providers must publish accurate listings, follow applicable labor, education, licensing, safeguarding, and anti-fraud requirements, protect applicant information, and communicate respectfully. Listings must not request unlawful fees or collect more personal information than is needed.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Content and matching</h2>
                    <p>Users are responsible for information they submit and must promptly correct inaccurate records. Rule-based and AI-assisted match results are decision-support tools; profile completeness and external verification can affect accuracy. The system does not make final hiring, training, scholarship, or eligibility decisions.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">User documents and permissions</h2>
                    <p>By registering, you may be asked for separate consent to process identity and supporting documents, share relevant profile information for opportunity matching, and receive optional notifications. Optional notification consent may be withdrawn through account or browser settings. Required permissions cannot be waived when they are necessary to complete a requested workflow.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Cookies and security preferences</h2>
                    <p>Essential cookies and browser storage support login sessions, account security, selected portal preferences, and temporary portal caching. We do not currently use advertising cookies. If optional analytics or tracking technologies are enabled later, they will be disclosed and handled according to the Privacy Policy and applicable law.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Account suspension and records</h2>
                    <p>Accounts or listings may be restricted, suspended, corrected, or removed to investigate misuse, protect users, preserve records for lawful municipal purposes, or comply with applicable requirements. Suspension is not a determination of a user's criminal or employment status.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Availability and liability</h2>
                    <p>The service is provided for municipal youth-development operations on an information-management basis. We work to keep it available and accurate but do not promise uninterrupted access or that every list, score, recommendation, document, or notification is complete or error-free. To the extent permitted by law, the portal and municipal operators are not liable for third-party decisions or losses caused by misuse, outages, false submitted information, or external services.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Service changes</h2>
                    <p>We may update these Terms and platform features. Material changes may be identified on this page and may require renewed consent for affected processing. Continued use after the effective date means you accept the revised Terms, subject to mandatory law.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Contact and complaints</h2>
                    <p>Questions or complaints may be directed through the system's Contact Support page or the appropriate SK Chairman or LYDO office. Personal-data complaints may also be raised with the National Privacy Commission.</p>
                </section>
            </div>
        </main>
    </div>
    <script>
        (function() {
            var sk = document.getElementById('skeleton-loader-tos');
            var rc = document.getElementById('real-content-tos');
            if (sk) sk.style.display = 'none';
            if (rc) rc.style.display = '';
        })();
    </script>
    <script>window.PANAON_BASE_PATH = '..';</script>
    <script src="../assets/js/cookie-notice.js" defer></script>
</body>

</html>