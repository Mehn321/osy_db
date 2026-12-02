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
            <p class="mb-10 text-sm text-slate-500">Last updated: August 20, 2026</p>
            <div class="space-y-8 leading-7 text-slate-600">
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Acceptable use</h2>
                    <p>Use the Youth Profiling System honestly and only for lawful education, training, employment, and community purposes. Keep your account credentials private and provide accurate information.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Provider responsibilities</h2>
                    <p>Providers must publish accurate details, follow applicable labor and safeguarding requirements, and communicate respectfully. Listings must not request inappropriate fees or personal information.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Content and matching</h2>
                    <p>You are responsible for information you submit. Matching suggestions are a support tool, not a promise of acceptance, employment, training placement, or any particular result.</p>
                </section>
                <section>
                    <h2 class="mb-2 text-xl font-bold text-slate-900">Service changes</h2>
                    <p>We may update, suspend, or remove features when needed to maintain the service, protect users, or comply with applicable requirements. We may also restrict accounts that misuse the platform.</p>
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
</body>

</html>