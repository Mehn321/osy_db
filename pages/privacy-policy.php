<?php
$pageTitle = 'Privacy Policy';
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
    <div id="skeleton-loader-pp" style="padding:4rem 2rem;max-width:56rem;margin:0 auto">
        <div class="skeleton-pulse" style="height:1rem;width:30%;margin-bottom:1rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:2.5rem;width:60%;margin-bottom:1rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:1rem;width:25%;margin-bottom:2rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:1rem;width:80%;margin-bottom:.5rem;border-radius:6px"></div>
        <div class="skeleton-pulse" style="height:1rem;width:65%;border-radius:6px"></div>
    </div>
    <div id="real-content-pp" style="display:none">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-5"><a href="../index.php" class="flex items-center gap-3 font-bold text-blue-900"><img src="../assets/images/logo.svg" alt="Panaon KK logo" class="h-10 w-10 object-contain">Youth Profiling System</a><a href="../index.php" class="text-sm font-semibold text-blue-900 hover:text-blue-700">Back to Home</a></div>
        </header>
        <main class="mx-auto max-w-4xl px-6 py-16">
            <p class="mb-3 text-sm font-bold uppercase tracking-[0.2em] text-blue-700">Your information</p>
            <h1 class="mb-4 text-4xl font-extrabold tracking-tight">Privacy Policy</h1>
            <p class="mb-10 text-sm text-slate-500">Last updated: December 13, 2026</p>
            <div class="space-y-8 leading-7 text-slate-600">
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Information we collect</h2>
                    <p>We collect information provided through registration, verification, profile updates, applications, support requests, and portal administration. This may include names and contact details, date of birth and age, location, education and skills, identity or residency documents, certificates, profile images, application records, notifications, account activity, and technical logs.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">How we use information</h2>
                    <p>Information is used to register and verify accounts, administer youth records, provide rule-based or AI-assisted matching, coordinate opportunities and follow-up, prevent fraud or misuse, deliver optional communications, generate authorized reports, and meet municipal or legal obligations. AI and notification providers receive only the data needed for the enabled feature and remain subject to applicable processing terms.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Sharing and access</h2>
                    <p>Access is role-based. SK Chairman and LYDO personnel may handle verification and registry duties; relevant employers or training providers may receive profile and application information for opportunity processing; and authorities may receive information when required by law or a valid request. We do not sell personal information or use submitted documents for unrelated advertising.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Retention and security</h2>
                    <p>Records are kept only as needed for active service, municipal records, audit, investigation, or applicable legal requirements. Security measures include account controls, role checks, uploads validation, and restricted administrative access, but no internet system can guarantee absolute security.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Cookies and browser storage</h2>
                    <p>The portal uses essential or security-related cookies, including a PHP session cookie, remembered-login and trusted-device cookies chosen by a user, and a role-preference cookie. These support authentication, fraud prevention, and navigation back to the selected portal. Browser session storage and local storage are also used for temporary page caching and interface preferences.</p>
                    <p class="mt-2">These essential and user-selected functions generally do not require separate opt-in consent, but users are shown a disclosure and can review this policy. The portal does not currently use advertising cookies or optional analytics that track users across websites. Any future optional cookie or tracking technology will require appropriate notice and consent where applicable.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Your rights and choices</h2>
                    <p>Subject to applicable law and legitimate record requirements, you may request access, correction, withdrawal of optional permissions, restriction or deletion, or information about a use or disclosure. Required data or consent may remain necessary to complete a verification or legal municipal workflow.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Notifications and minors</h2>
                    <p>Browser push, email, and SMS notifications are optional where supported and can be declined or disabled. Registration for a person under 18 should include appropriate parent or guardian acknowledgment. The parent or guardian may submit privacy requests on the minor's behalf when locally authorized.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Contact and complaints</h2>
                    <p>For corrections or privacy questions, contact the SK Chairman or LYDO through the portal's Support channels. Complaints may also be directed to the National Privacy Commission through its official website or office.</p>
                </section>
            </div>
        </main>
    </div>
    <script>
        (function() {
            var sk = document.getElementById('skeleton-loader-pp');
            var rc = document.getElementById('real-content-pp');
            if (sk) sk.style.display = 'none';
            if (rc) rc.style.display = '';
        })();
    </script>
    <script>window.PANAON_BASE_PATH = '..';</script>
    <script src="../assets/js/cookie-notice.js" defer></script>
</body>

</html>