<?php
$pageTitle = 'About Us';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <style>
        @layer base {

            html,
            body {
                margin: 0;
                padding: 0;
            }

            body {
                overscroll-behavior: none;
            }
        }

        ::-webkit-scrollbar {
            display: none;
        }

        /* ── Hover animations & Gradients (Copied from index) ── */
        .grad-text {
            background: linear-gradient(135deg, #00288e 0%, #6b538c 60%, #525c87 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .tilt-card {
            transition: transform .35s cubic-bezier(.25, .46, .45, .94), box-shadow .35s ease;
        }

        .tilt-card:hover {
            transform: translateY(-6px) rotate(-0.5deg);
            box-shadow: 0 20px 60px rgba(0, 40, 142, .12);
        }

        @keyframes floatBlob {

            0%,
            100% {
                transform: translateY(0) scale(1);
            }

            50% {
                transform: translateY(-24px) scale(1.04);
            }
        }

        .blob {
            animation: floatBlob 7s ease-in-out infinite;
        }

        .blob-2 {
            animation: floatBlob 9s 2s ease-in-out infinite;
        }

        /* ── Footer gradient ── */
        footer {
            background: linear-gradient(160deg, #1a1e2e 0%, #0d1422 100%) !important;
        }

        footer,
        footer a,
        footer p,
        footer h4,
        footer span {
            color: #c5c6d0 !important;
        }

        footer a:hover {
            color: #a8b4ff !important;
        }

        footer .text-primary {
            color: #a8b4ff !important;
        }

        footer .border-outline-variant\/15 {
            border-color: rgba(255, 255, 255, .08) !important;
        }

        /* ── Skeleton loading ── */
        .skeleton-pulse {
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            animation: skeleton-shimmer 1.4s ease-in-out infinite;
            border-radius: 6px;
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

    <script src="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/js/tailwind.js"></script>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "surface-variant": "#e1e2e4",
                        "primary": "#00288e",
                        "primary-container": "#1e40af",
                        "on-primary": "#ffffff",
                        "secondary": "#525c87",
                        "on-secondary": "#ffffff",
                        "background": "#f8f9fb",
                        "surface": "#f8f9fb",
                        "on-surface": "#191c1e",
                        "surface-container-low": "#f3f4f6",
                        "surface-container-lowest": "#ffffff",
                        "surface-container": "#edeef0",
                        "surface-container-high": "#e7e8ea",
                        "surface-container-highest": "#e1e2e4",
                        "surface-bright": "#f8f9fb",
                        "outline": "#757684",
                        "outline-variant": "#c5c6d0",
                        "error": "#ba1a1a",
                        "error-container": "#ffdad6",
                        "on-error-container": "#93000a",
                        "tertiary": "#6b538c",
                        "on-surface-variant": "#44474f",
                        "on-background": "#191c1e"
                    },
                    borderRadius: {
                        DEFAULT: "0.25rem",
                        lg: "0.5rem",
                        xl: "0.75rem",
                        full: "9999px"
                    },
                    fontFamily: {
                        headline: ["Inter"],
                        display: ["Inter"],
                        body: ["Inter"],
                        label: ["Inter"]
                    }
                }
            }
        };
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&display=swap" rel="stylesheet" />
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg" />
    <link rel="stylesheet" href="https://unpkg.com/aos@2.3.4/dist/aos.css" />
    <script src="https://unpkg.com/aos@2.3.4/dist/aos.js"></script>
    <title><?= htmlspecialchars($pageTitle); ?> - Youth Profiling System</title>
</head>

<body class="bg-surface font-body text-on-surface">
    <div id="skeleton-loader" class="p-8">
        <div class="skeleton-pulse h-6 w-1/3 mb-4"></div>
        <div class="skeleton-pulse h-4 w-2/3 mb-2"></div>
        <div class="skeleton-pulse h-4 w-1/2"></div>
    </div>
    <div id="real-content" class="hidden">

        <header class="fixed top-0 w-full z-50 bg-surface/80 backdrop-blur-xl shadow-[0_1px_8px_rgba(0,14,83,0.04)]">
            <div class="h-16 max-w-7xl mx-auto px-6 lg:px-12 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <img src="../assets/images/logo.svg" alt="Panaon KK logo" class="w-8 h-8 rounded-lg object-contain" />
                    <span class="text-lg font-headline font-bold tracking-tight text-primary">Youth Profiling System</span>
                </div>
                <nav class="hidden md:flex items-center gap-10 absolute left-1/2 -translate-x-1/2">
                    <a href="../index.php" class="text-sm text-on-surface-variant hover:text-on-surface transition-colors">Home</a>
                    <a href="about.php" class="transition-colors text-primary font-semibold">About</a>
                </nav>
                <div class="flex items-center gap-4">
                    <div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center">
                        <span class="material-symbols-outlined text-on-primary text-[18px]">person</span>
                    </div>
                </div>
            </div>
        </header>

        <div class="pt-16"></div>

        <!-- Hero / Header Section for About -->
        <section class="relative w-full py-24 lg:py-32 overflow-hidden bg-surface-container-low" style="background: linear-gradient(160deg, #f8f9fb 0%, #eef1ff 100%);">
            <!-- Floating decorative blobs -->
            <div class="blob absolute top-0 right-10 w-64 h-64 rounded-full z-0 pointer-events-none" style="background:radial-gradient(circle,rgba(0,40,142,.08) 0%,transparent 70%);"></div>
            <div class="blob-2 absolute bottom-10 left-10 w-72 h-72 rounded-full z-0 pointer-events-none" style="background:radial-gradient(circle,rgba(107,83,140,.06) 0%,transparent 70%);"></div>

            <div class="relative z-10 max-w-4xl mx-auto px-6 text-center">
                <p class="mb-4 text-sm font-label font-bold uppercase tracking-[0.2em] text-primary" data-aos="fade-up">About the platform</p>
                <h1 class="mb-6 text-4xl lg:text-6xl lg:leading-tight font-display font-extrabold tracking-tight text-on-surface" data-aos="fade-up" data-aos-delay="100">
                    Youth Profiling <span class="grad-text">System</span>
                </h1>
                <p class="text-xl leading-relaxed text-on-surface-variant max-w-2xl mx-auto font-medium" data-aos="fade-up" data-aos-delay="200">
                    A community platform for recording youth profiles and organizing local pathways to learning and work.
                </p>
            </div>
        </section>

        <main class="w-full bg-surface pb-24">
            <div class="max-w-7xl mx-auto px-6 lg:px-12 relative -mt-12 z-20">
                <section class="grid lg:grid-cols-[1.1fr_.9fr] gap-8 items-stretch" aria-labelledby="about-purpose">
                    <div class="bg-surface-container-lowest p-8 lg:p-12 rounded-2xl shadow-xl border border-outline-variant/15" data-aos="fade-up" data-aos-delay="300">
                        <p class="text-sm font-label font-bold uppercase tracking-[0.18em] text-primary mb-3">The purpose</p>
                        <h2 id="about-purpose" class="text-2xl lg:text-3xl font-headline font-bold text-on-surface mb-5">Make local information easier to use.</h2>
                        <div class="space-y-4 text-base leading-relaxed text-on-surface-variant">
                            <p>
                                Young people can create a profile with information such as their education, skills, interests, and location. They can browse opportunities listed in the system, including job openings, vocational training, and scholarships.
                            </p>
                            <p>
                                Employers and training providers can manage relevant listings and review applications. Local administrators can use profile and opportunity tools to support their community work.
                            </p>
                        </div>
                    </div>
                    <div class="relative overflow-hidden rounded-2xl p-8 lg:p-10 text-white shadow-xl" style="background:linear-gradient(145deg,#00288e 0%,#344fa8 62%,#6b538c 100%);" data-aos="fade-up" data-aos-delay="400">
                        <div class="absolute -right-16 -top-16 w-56 h-56 rounded-full pointer-events-none" style="background:radial-gradient(circle,rgba(255,255,255,.2) 0%,transparent 70%);"></div>
                        <div class="relative">
                            <span class="material-symbols-outlined text-4xl mb-5">lightbulb</span>
                            <h2 class="text-2xl font-headline font-bold mb-4">A tool for exploring next steps</h2>
                            <p class="text-sm leading-relaxed text-blue-100">
                                Profile details and opportunity requirements can help surface options to explore. The system supports discovery and coordination; it does not promise a job, training placement, scholarship, or application outcome.
                            </p>
                            <a href="../index.php#paths-section" class="inline-flex items-center gap-2 mt-7 rounded-lg bg-white px-5 py-3 text-sm font-bold text-primary hover:bg-blue-50 transition">
                                Explore the platform
                                <span class="material-symbols-outlined text-lg">arrow_forward</span>
                            </a>
                        </div>
                    </div>
                </section>

                <section class="mt-20" aria-labelledby="about-roles">
                    <div class="max-w-3xl mx-auto text-center mb-10" data-aos="fade-up">
                        <p class="text-sm font-label font-bold uppercase tracking-[0.18em] text-primary mb-3">Who it serves</p>
                        <h2 id="about-roles" class="text-3xl md:text-4xl font-headline font-bold text-on-surface">Different tools for community roles</h2>
                        <p class="mt-4 text-on-surface-variant leading-relaxed">The available features depend on the account role and its permissions.</p>
                    </div>
                    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                        <article class="tilt-card bg-surface-container-lowest p-7 rounded-xl border border-outline-variant/15 shadow-sm" data-aos="fade-up">
                            <div class="w-12 h-12 rounded-full flex items-center justify-center text-primary mb-5" style="background:linear-gradient(135deg,#eef1ff,#dce1ff);">
                                <span class="material-symbols-outlined">school</span>
                            </div>
                            <h3 class="font-headline font-bold text-lg text-on-surface mb-2">Young people</h3>
                            <p class="text-sm leading-relaxed text-on-surface-variant">Create and maintain a profile, explore listed opportunities, and follow applications through the available account tools.</p>
                        </article>
                        <article class="tilt-card bg-surface-container-lowest p-7 rounded-xl border border-outline-variant/15 shadow-sm" data-aos="fade-up" data-aos-delay="80">
                            <div class="w-12 h-12 rounded-full flex items-center justify-center text-tertiary mb-5" style="background:linear-gradient(135deg,#f3eeff,#e9d8ff);">
                                <span class="material-symbols-outlined">domain</span>
                            </div>
                            <h3 class="font-headline font-bold text-lg text-on-surface mb-2">Employers &amp; providers</h3>
                            <p class="text-sm leading-relaxed text-on-surface-variant">Eligible provider accounts can publish the types of job, training, or scholarship opportunities their role supports and manage incoming applications.</p>
                        </article>
                        <article class="tilt-card bg-surface-container-lowest p-7 rounded-xl border border-outline-variant/15 shadow-sm" data-aos="fade-up" data-aos-delay="160">
                            <div class="w-12 h-12 rounded-full flex items-center justify-center text-secondary mb-5" style="background:linear-gradient(135deg,#e8eaf6,#c5cae9);">
                                <span class="material-symbols-outlined">groups</span>
                            </div>
                            <h3 class="font-headline font-bold text-lg text-on-surface mb-2">Local administrators</h3>
                            <p class="text-sm leading-relaxed text-on-surface-variant">LYDO and SK Chairman accounts have role-specific tools for working with youth profiles and local program information.</p>
                        </article>
                        <article class="tilt-card bg-surface-container-lowest p-7 rounded-xl border border-outline-variant/15 shadow-sm" data-aos="fade-up" data-aos-delay="240">
                            <div class="w-12 h-12 rounded-full flex items-center justify-center text-primary mb-5" style="background:linear-gradient(135deg,#e8f7f4,#c9eee5);">
                                <span class="material-symbols-outlined">manage_search</span>
                            </div>
                            <h3 class="font-headline font-bold text-lg text-on-surface mb-2">Opportunity discovery</h3>
                            <p class="text-sm leading-relaxed text-on-surface-variant">Browse listings and review their descriptions, location, requirements, deadlines, and other details provided by the listing account.</p>
                        </article>
                    </div>
                </section>

                <section class="mt-20 rounded-2xl p-8 lg:p-12 grad-section-blue border border-outline-variant/15" aria-labelledby="about-how">
                    <div class="text-center max-w-3xl mx-auto mb-10" data-aos="fade-up">
                        <p class="text-sm font-label font-bold uppercase tracking-[0.18em] text-primary mb-3">A simple flow</p>
                        <h2 id="about-how" class="text-3xl md:text-4xl font-headline font-bold text-on-surface">From profile to possibility</h2>
                    </div>
                    <div class="grid gap-6 md:grid-cols-3">
                        <div class="bg-white/80 backdrop-blur p-6 rounded-xl border border-white" data-aos="fade-up">
                            <span class="inline-flex w-10 h-10 items-center justify-center rounded-full bg-primary text-white font-bold">01</span>
                            <h3 class="mt-4 font-headline font-bold text-lg text-on-surface">Build a profile</h3>
                            <p class="mt-2 text-sm leading-relaxed text-on-surface-variant">Add the profile information requested by the system, such as skills, education, interests, and location.</p>
                        </div>
                        <div class="bg-white/80 backdrop-blur p-6 rounded-xl border border-white" data-aos="fade-up" data-aos-delay="100">
                            <span class="inline-flex w-10 h-10 items-center justify-center rounded-full bg-tertiary text-white font-bold">02</span>
                            <h3 class="mt-4 font-headline font-bold text-lg text-on-surface">Explore listings</h3>
                            <p class="mt-2 text-sm leading-relaxed text-on-surface-variant">Review current job, training, and scholarship listings and check each provider’s stated criteria and details.</p>
                        </div>
                        <div class="bg-white/80 backdrop-blur p-6 rounded-xl border border-white" data-aos="fade-up" data-aos-delay="200">
                            <span class="inline-flex w-10 h-10 items-center justify-center rounded-full bg-secondary text-white font-bold">03</span>
                            <h3 class="mt-4 font-headline font-bold text-lg text-on-surface">Take the next step</h3>
                            <p class="mt-2 text-sm leading-relaxed text-on-surface-variant">Apply through the available system features and follow up with the listing provider when you need to confirm information.</p>
                        </div>
                    </div>
                </section>

                <aside class="mt-8 flex gap-4 rounded-xl border border-amber-200 bg-amber-50 p-6 text-amber-950" aria-label="Important opportunity information" data-aos="fade-up">
                    <span class="material-symbols-outlined shrink-0 text-amber-700">info</span>
                    <p class="text-sm leading-relaxed">
                        <strong>Please check listing details directly.</strong> Opportunity information is supplied by the account that posts it and may change. Confirm requirements, availability, deadlines, and any costs with the provider. A profile or suggested match does not guarantee eligibility, acceptance, employment, or placement.
                    </p>
                </aside>
            </div>
        </main>

        <footer class="w-full bg-surface-container-low pt-16 pb-12 mt-auto">
            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-12 mb-12">
                    <!-- Brand -->
                    <div class="space-y-4">
                        <div class="flex items-center gap-2">
                            <span class="text-lg font-headline font-bold tracking-tight text-primary">Youth Profiling System</span>
                        </div>
                        <p class="text-sm text-on-surface-variant leading-relaxed max-w-xs">
                            A platform for youth profiles and local job, training, and scholarship opportunities.
                        </p>
                    </div>

                    <!-- Navigation -->
                    <div class="space-y-4">
                        <h4 class="text-xs font-label font-bold uppercase tracking-widest text-on-surface-variant">Navigation</h4>
                        <nav class="flex flex-col gap-2">
                            <a class="text-sm text-on-surface hover:text-primary transition-colors" href="../index.php">Home</a>
                            <a class="text-sm text-on-surface hover:text-primary transition-colors" href="about.php">About</a>
                        </nav>
                    </div>

                    <!-- Support -->
                    <div class="space-y-4">
                        <h4 class="text-xs font-label font-bold uppercase tracking-widest text-on-surface-variant">Support</h4>
                        <nav class="flex flex-col gap-2">
                            <a class="text-sm text-on-surface hover:text-primary transition-colors" href="#">Contact Support</a>
                            <a class="text-sm text-on-surface hover:text-primary transition-colors" href="privacy-policy.php">Privacy Policy</a>
                            <a class="text-sm text-on-surface hover:text-primary transition-colors" href="terms-of-service.php">Terms of Service</a>
                        </nav>
                    </div>
                </div>

                <div class="pt-8 border-t border-outline-variant/15 flex flex-col md:flex-row justify-between items-center gap-4 text-xs font-label text-on-surface-variant">
                    <p>© <?= date('Y'); ?> Youth Profiling System.</p>
                    <div class="flex gap-6">
                        <a class="hover:text-primary" href="#">Facebook</a>
                        <a class="hover:text-primary" href="#">Twitter</a>
                        <a class="hover:text-primary" href="#">Instagram</a>
                    </div>
                </div>
            </div>
        </footer>

        <script>
            if (typeof AOS !== 'undefined') {
                AOS.init({
                    once: true
                });
            }
        </script>
    </div><!-- end #real-content -->
    <script>
        (function() {
            var sk = document.getElementById('skeleton-loader');
            var rc = document.getElementById('real-content');
            if (sk) sk.style.display = 'none';
            if (rc) rc.classList.remove('hidden');
        })();
    </script>
</body>

</html>