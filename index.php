<?php
/*  index.php – Official Youth Landing Page for the Panaon Youth Profiling System */
require_once __DIR__ . '/init.php';

// Fetch active open opportunities (cached for 3 minutes to avoid hitting remote DB on every page load)
$openOpportunities = [];
try {
    $landingCache = new Cache(180);
    $openOpportunities = $landingCache->remember('landing_open_opportunities', function() use ($database) {
        $oppModel = new Opportunity($database);
        $oppModel->autoCloseExpired();

        $opps = $database->fetchAll(
            "SELECT o.*, 
                    COALESCE(u.fullname, o.training_provider, 'Public Employment Service Office') AS provider_name, 
                    u.provider_type 
             FROM opportunities o 
             LEFT JOIN users u ON o.created_by = u.id 
             WHERE o.status = 'Open' AND (o.deadline IS NULL OR o.deadline >= CURDATE())
             ORDER BY o.created_at DESC"
        );

        if (!empty($opps)) {
            $oppIds = array_column($opps, 'id');
            $placeholders = implode(',', array_fill(0, count($oppIds), '?'));
            $skillsData = $database->fetchAll(
                "SELECT opportunity_id, skill, importance_level 
                 FROM opportunity_required_skills 
                 WHERE opportunity_id IN ($placeholders)
                 ORDER BY importance_level, created_at",
                $oppIds,
                str_repeat('i', count($oppIds))
            );
            $skillsMap = [];
            foreach ($skillsData as $row) {
                $skillsMap[$row['opportunity_id']][] = $row['skill'];
            }
            foreach ($opps as &$opp) {
                $opp['required_skills'] = $skillsMap[$opp['id']] ?? [];
            }
            unset($opp);
        }
        return $opps;
    }, 180) ?? [];
} catch (Exception $e) {
    error_log("Failed to load opportunities on index.php: " . $e->getMessage());
    $openOpportunities = [];
}

$pesoJobs = array_values(array_filter($openOpportunities, function($item) {
    return ($item['type'] ?? '') === 'Job Opening';
}));

$tesdaPrograms = array_values(array_filter($openOpportunities, function($item) {
    return ($item['type'] ?? '') !== 'Job Opening';
}));

$isYouthLoggedIn = ($user->isLoggedIn() && ($_SESSION['role'] ?? '') === 'youth');
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Youth Profiling System | Panaon KK Portal</title>
    <link rel="icon" type="image/svg+xml" href="assets/images/logo.svg" />

    <!-- Reset / base styles -->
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

            main>:first-child {
                margin-top: 0 !important;
            }

            main>:last-child {
                margin-bottom: 0 !important;
            }
        }

        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        [x-cloak] {
            display: none !important;
        }
    </style>

    <!-- Tailwind CSS -->
    <script src="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/js/tailwind.js"></script>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    animation: {
                        'blob': 'blob 7s infinite',
                        'shimmer': 'shimmer 2s linear infinite',
                        'float': 'float 6s ease-in-out infinite',
                    },
                    keyframes: {
                        blob: {
                            '0%': { transform: 'translate(0px, 0px) scale(1)' },
                            '33%': { transform: 'translate(30px, -50px) scale(1.1)' },
                            '66%': { transform: 'translate(-20px, 20px) scale(0.9)' },
                            '100%': { transform: 'translate(0px, 0px) scale(1)' },
                        },
                        shimmer: {
                            from: { backgroundPosition: '200% 0' },
                            to: { backgroundPosition: '-200% 0' },
                        },
                        float: {
                            '0%, 100%': { transform: 'translateY(0)' },
                            '50%': { transform: 'translateY(-20px)' },
                        }
                    },
                    colors: {
                        "surface-variant": "#e1e2e4",
                        "primary": "#00288e",
                        "primary-container": "#1e40af",
                        "primary-fixed": "#dce1ff",
                        "on-primary": "#ffffff",
                        "secondary": "#525c87",
                        "on-secondary": "#ffffff",
                        "tertiary": "#6b538c",
                        "on-tertiary": "#ffffff",
                        "background": "#f8f9fb",
                        "on-background": "#191c1e",
                        "surface": "#f8f9fb",
                        "on-surface": "#191c1e",
                        "on-surface-variant": "#44474f",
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
                        "on-error-container": "#93000a"
                    },
                    borderRadius: {
                        DEFAULT: "0.25rem",
                        lg: "0.5rem",
                        xl: "0.75rem",
                        '2xl': "1rem",
                        '3xl': "1.5rem",
                        full: "9999px"
                    },
                    fontFamily: {
                        headline: ["Inter", "sans-serif"],
                        display: ["Inter", "sans-serif"],
                        body: ["Inter", "sans-serif"],
                        label: ["Inter", "sans-serif"]
                    }
                }
            }
        };
    </script>

    <!-- Material Icons & Inter Font -->
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap"
        rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet" />

    <!-- AOS & AlpineJS -->
    <link rel="stylesheet" href="https://unpkg.com/aos@2.3.4/dist/aos.css" />
    <script src="https://unpkg.com/aos@2.3.4/dist/aos.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        /* ── Animations ── */
        @keyframes heroSlideUp {
            from {
                opacity: 0;
                transform: translateY(35px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .hero-title {
            animation: heroSlideUp 0.85s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .hero-sub {
            animation: heroSlideUp 0.85s 0.2s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .hero-cta {
            animation: heroSlideUp 0.85s 0.35s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .hero-stats {
            animation: heroSlideUp 0.85s 0.5s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        @keyframes floatBlob {
            0%, 100% {
                transform: translateY(0) scale(1);
            }
            50% {
                transform: translateY(-20px) scale(1.05);
            }
        }

        .blob-1 { animation: floatBlob 7s ease-in-out infinite; }
        .blob-2 { animation: floatBlob 9s 2s ease-in-out infinite; }
        .blob-3 { animation: floatBlob 11s 4s ease-in-out infinite; }

        .grad-text {
            background: linear-gradient(135deg, #00288e 0%, #6b538c 55%, #1e40af 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .tilt-card {
            transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1), box-shadow 0.3s ease;
        }

        .tilt-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 45px rgba(0, 40, 142, 0.08);
        }

        .step-transition {
            transition: all 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }
    </style>

    <script>
        window.INITIAL_OPPORTUNITIES = <?php echo json_encode($openOpportunities, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.IS_YOUTH_LOGGED_IN = <?php echo json_encode($isYouthLoggedIn); ?>;
    </script>
</head>

<body class="bg-surface font-body text-on-surface antialiased"
    x-data="{
        mobileNavOpen: false,
        opportunityModalOpen: false,
        opportunityFilter: 'all',
        selectedOpportunity: null,
        searchQuery: '',
        opportunities: window.INITIAL_OPPORTUNITIES || [],
        get filteredOpportunities() {
            return this.opportunities.filter(opp => {
                const matchesFilter = 
                    this.opportunityFilter === 'all' ? true :
                    this.opportunityFilter === 'jobs' ? opp.type === 'Job Opening' :
                    opp.type !== 'Job Opening';
                
                if (!matchesFilter) return false;
                
                if (!this.searchQuery.trim()) return true;
                
                const q = this.searchQuery.toLowerCase();
                const title = (opp.title || '').toLowerCase();
                const location = (opp.location || '').toLowerCase();
                const provider = (opp.provider_name || opp.training_provider || '').toLowerCase();
                const desc = (opp.description || '').toLowerCase();
                const skills = Array.isArray(opp.required_skills) ? opp.required_skills.join(' ').toLowerCase() : '';
                
                return title.includes(q) || location.includes(q) || provider.includes(q) || desc.includes(q) || skills.includes(q);
            });
        },
        openOpportunitiesModal(filter = 'all') {
            this.opportunityFilter = filter;
            this.searchQuery = '';
            this.selectedOpportunity = null;
            this.opportunityModalOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        closeOpportunitiesModal() {
            this.opportunityModalOpen = false;
            this.selectedOpportunity = null;
            document.body.classList.remove('overflow-hidden');
        },
        viewOpportunity(opp) {
            this.selectedOpportunity = opp;
            this.opportunityModalOpen = true;
            document.body.classList.add('overflow-hidden');
        }
    }"
    @keydown.escape.window="if (opportunityModalOpen) closeOpportunitiesModal()"
    x-init="
        const urlParams = new URLSearchParams(window.location.search);
        const track = urlParams.get('track') || urlParams.get('view');
        if (track === 'jobs' || track === 'peso') {
            openOpportunitiesModal('jobs');
        } else if (track === 'training' || track === 'tesda') {
            openOpportunitiesModal('training');
        }
    ">

    <!-- NAVIGATION HEADER -->
    <header class="fixed top-0 w-full z-50 bg-white/90 dark:bg-slate-900/90 backdrop-blur-md border-b border-slate-200/80 dark:border-slate-800 shadow-sm transition-all duration-300">
        <div class="h-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-12 flex items-center justify-between">
            <!-- Brand / Logo -->
            <a href="index.php" class="flex items-center gap-3 group">
                <img src="assets/images/logo.svg" alt="Panaon KK logo" class="w-11 h-11 object-contain group-hover:scale-105 transition-transform" />
                <div class="flex flex-col text-left">
                    <span class="text-base font-headline font-extrabold tracking-tight text-primary leading-tight">Panaon Youth Portal</span>
                    <span class="text-[10px] font-semibold tracking-wider uppercase text-slate-500">Katipunan ng Kabataan</span>
                </div>
            </a>

            <!-- Desktop Navigation Links -->
            <nav class="hidden lg:flex items-center gap-8 text-sm font-semibold text-slate-700 dark:text-slate-300">
                <a href="#how-it-works" class="hover:text-primary transition-colors">How It Works</a>
                <a href="#matching-system" class="hover:text-primary transition-colors">8-Factor AI Matching</a>
                <a href="#opportunity-tracks" class="hover:text-primary transition-colors">PESO &amp; TESDA Tracks</a>
                <a href="#opportunity-tracks" class="hover:text-primary transition-colors">Opportunity Pathways</a>
                <a href="#faq" class="hover:text-primary transition-colors">FAQ</a>
                <a href="#about" class="hover:text-primary transition-colors">About Us</a>
            </nav>

            <!-- Actions (Login & Register) -->
            <div class="hidden sm:flex items-center gap-3">
                <a href="pages/youth-login.php"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold text-primary border border-primary/20 hover:bg-primary/5 transition-all whitespace-nowrap">
                    <span class="material-symbols-outlined text-[18px]">login</span>
                    Sign In
                </a>
                <a href="pages/youth-signup.php"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold bg-primary text-white hover:bg-primary-container shadow-md hover:shadow-lg transition-all whitespace-nowrap">
                    <span class="material-symbols-outlined text-[18px]">how_to_reg</span>
                    Youth Sign Up
                </a>
            </div>

            <!-- Mobile Hamburger Button -->
            <button type="button" @click="mobileNavOpen = !mobileNavOpen" class="lg:hidden p-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg focus:outline-none">
                <span class="material-symbols-outlined text-2xl" x-text="mobileNavOpen ? 'close' : 'menu'">menu</span>
            </button>
        </div>

        <!-- Mobile Drawer -->
        <div x-show="mobileNavOpen" x-transition.origin.top class="lg:hidden bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 px-6 py-5 space-y-4">
            <nav class="flex flex-col gap-3 font-semibold text-slate-800 dark:text-slate-200">
                <a href="#how-it-works" @click="mobileNavOpen = false" class="py-2 border-b border-slate-100 dark:border-slate-800">How It Works</a>
                <a href="#matching-system" @click="mobileNavOpen = false" class="py-2 border-b border-slate-100 dark:border-slate-800">8-Factor AI Matching</a>
                <a href="#opportunity-tracks" @click="mobileNavOpen = false" class="py-2 border-b border-slate-100 dark:border-slate-800">PESO &amp; TESDA Tracks</a>
                <a href="#opportunity-tracks" @click="mobileNavOpen = false" class="py-2 border-b border-slate-100 dark:border-slate-800">Opportunity Pathways</a>
                <a href="#faq" @click="mobileNavOpen = false" class="py-2 border-b border-slate-100 dark:border-slate-800">Frequently Asked Questions</a>
                <a href="#about" @click="mobileNavOpen = false" class="py-2">About Portal</a>
            </nav>
            <div class="flex flex-col sm:hidden gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                <a href="pages/youth-login.php" class="w-full py-2.5 text-center font-bold text-primary border border-primary/20 rounded-xl">Sign In</a>
                <a href="pages/youth-signup.php" class="w-full py-2.5 text-center font-bold bg-primary text-white rounded-xl shadow">Youth Sign Up</a>
            </div>
        </div>
    </header>

    <main class="w-full pt-16">

        <!-- HERO SECTION -->
        <section id="hero" class="relative w-full min-h-[640px] lg:min-h-[720px] flex items-center justify-center overflow-hidden bg-slate-900">
            <!-- Background Image -->
            <img src="assets/images/hero_background.jpg" alt="Panaon youth training and collaborating"
                class="absolute inset-0 w-full h-full object-cover object-center opacity-40 z-0"
                decoding="async" fetchpriority="high" />
            <!-- Deep Civic Blue Gradient Overlay -->
            <div class="absolute inset-0 z-10 bg-gradient-to-b from-slate-950/75 via-blue-950/85 to-slate-950/95"></div>

            <!-- Floating Subtle Blobs -->
            <div class="blob-1 absolute -top-12 left-10 w-72 h-72 rounded-full z-10 pointer-events-none bg-blue-600/20 blur-3xl"></div>
            <div class="blob-2 absolute bottom-12 right-10 w-96 h-96 rounded-full z-10 pointer-events-none bg-purple-600/20 blur-3xl"></div>

            <!-- Hero Content -->
            <div class="relative z-20 max-w-5xl mx-auto px-6 py-20 lg:py-28 text-center flex flex-col items-center">
                <!-- Civic Badge -->
                <div class="hero-title inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-bold tracking-wide text-blue-200 bg-white/10 backdrop-blur-md border border-white/20 mb-6 shadow-sm">
                    <span>🇵🇭</span>
                    <span>Municipality of Panaon • Province of Misamis Occidental</span>
                </div>

                <!-- Main Headline -->
                <h1 class="hero-title font-display font-black text-4xl sm:text-5xl md:text-6xl text-white tracking-tight leading-tight mb-6 max-w-4xl">
                    Official Katipunan ng Kabataan <br class="hidden sm:inline" />
                    <span class="bg-gradient-to-r from-blue-300 via-indigo-200 to-purple-300 bg-clip-text text-transparent">Profiling &amp; Career Matching System</span>
                </h1>

                <!-- Subheadline with Truthful Context -->
                <p class="hero-sub text-base sm:text-lg md:text-xl text-blue-100/90 font-normal leading-relaxed max-w-2xl mb-10">
                    Empowering youth aged 15–30 across all 16 barangays of Panaon. Get verified by your local Sangguniang Kabataan (SK) Chairman, match directly with PESO employment openings and TESDA vocational training, and receive real-time SMS updates.
                </p>

                <!-- Hero Action Buttons -->
                <div class="hero-cta flex flex-col sm:flex-row items-center justify-center gap-4 w-full max-w-md sm:max-w-none mb-14">
                    <a href="pages/youth-signup.php"
                        class="w-full sm:w-auto px-8 py-4 rounded-xl font-bold text-white bg-gradient-to-r from-blue-600 to-indigo-700 hover:from-blue-700 hover:to-indigo-800 shadow-xl hover:shadow-blue-900/40 hover:-translate-y-0.5 transition-all flex items-center justify-center gap-2.5">
                        <span class="material-symbols-outlined text-[20px]">how_to_reg</span>
                        Create Free Youth Account
                    </a>
                    <a href="pages/youth-login.php"
                        class="w-full sm:w-auto px-8 py-4 rounded-xl font-bold text-white bg-white/10 hover:bg-white/20 border border-white/30 backdrop-blur-md hover:-translate-y-0.5 transition-all flex items-center justify-center gap-2.5">
                        <span class="material-symbols-outlined text-[20px]">login</span>
                        Sign In to Your Portal
                    </a>
                </div>

                <!-- Civic Realities Strip (Zero False Claims) -->
                <div class="hero-stats w-full grid grid-cols-2 md:grid-cols-4 gap-4 pt-8 border-t border-white/15 max-w-4xl">
                    <div class="p-3 bg-white/5 backdrop-blur-sm rounded-xl border border-white/10 text-center">
                        <p class="text-xl sm:text-2xl font-black text-white">16</p>
                        <p class="text-xs font-medium text-blue-200 uppercase tracking-wider mt-0.5">Barangays Connected</p>
                    </div>
                    <div class="p-3 bg-white/5 backdrop-blur-sm rounded-xl border border-white/10 text-center">
                        <p class="text-xl sm:text-2xl font-black text-white">8-Factor</p>
                        <p class="text-xs font-medium text-blue-200 uppercase tracking-wider mt-0.5">Objective AI Matching</p>
                    </div>
                    <div class="p-3 bg-white/5 backdrop-blur-sm rounded-xl border border-white/10 text-center">
                        <p class="text-xl sm:text-2xl font-black text-white">PESO &amp; TESDA</p>
                        <p class="text-xs font-medium text-blue-200 uppercase tracking-wider mt-0.5">Designated Providers</p>
                    </div>
                    <div class="p-3 bg-white/5 backdrop-blur-sm rounded-xl border border-white/10 text-center">
                        <p class="text-xl sm:text-2xl font-black text-white">100% Free</p>
                        <p class="text-xs font-medium text-blue-200 uppercase tracking-wider mt-0.5">Official Public Service</p>
                    </div>
                </div>
            </div>

            <!-- Wave Bottom Divider -->
            <div class="absolute bottom-0 left-0 w-full pointer-events-none overflow-hidden leading-none z-20">
                <svg viewBox="0 0 1200 120" preserveAspectRatio="none" class="relative block w-full h-12 text-surface fill-current">
                    <path d="M321.39,56.44c58-10.79,114.16-30.13,172-41.86,82.39-16.72,168.19-17.73,250.45-.39C823.78,31,906.67,72,985.66,92.83c70.05,18.48,146.53,26.09,214.34,3V120H0V95.8C59.71,118.08,130.83,121.31,200,105,242.45,95,282.8,70.52,321.39,56.44Z"></path>
                </svg>
            </div>
        </section>

        <!-- OFFICIAL GOVERNANCE & ECOSYSTEM STRIP -->
        <section class="w-full py-12 bg-surface border-b border-slate-200/70 dark:border-slate-800">
            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <p class="text-center text-xs font-bold text-slate-500 uppercase tracking-widest mb-8">
                    An Integrated Civic Collaboration Across Panaon Local Government &amp; National Agencies
                </p>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-6 items-center justify-center text-center">
                    <!-- Entity 1: LGU Panaon -->
                    <div class="p-4 bg-white dark:bg-slate-800 rounded-xl border border-slate-200/80 dark:border-slate-700 shadow-sm flex flex-col items-center">
                        <span class="material-symbols-outlined text-3xl text-blue-800 dark:text-blue-400 mb-1">location_city</span>
                        <h4 class="text-sm font-bold text-slate-900 dark:text-white">LGU Panaon</h4>
                        <p class="text-[11px] text-slate-500 mt-1">Municipal Governance</p>
                    </div>
                    <!-- Entity 2: Panaon LYDO -->
                    <div class="p-4 bg-white dark:bg-slate-800 rounded-xl border border-slate-200/80 dark:border-slate-700 shadow-sm flex flex-col items-center">
                        <span class="material-symbols-outlined text-3xl text-indigo-700 dark:text-indigo-400 mb-1">supervised_user_circle</span>
                        <h4 class="text-sm font-bold text-slate-900 dark:text-white">Panaon LYDO</h4>
                        <p class="text-[11px] text-slate-500 mt-1">Youth Development Office</p>
                    </div>
                    <!-- Entity 3: Sangguniang Kabataan -->
                    <div class="p-4 bg-white dark:bg-slate-800 rounded-xl border border-slate-200/80 dark:border-slate-700 shadow-sm flex flex-col items-center">
                        <span class="material-symbols-outlined text-3xl text-purple-700 dark:text-purple-400 mb-1">verified_user</span>
                        <h4 class="text-sm font-bold text-slate-900 dark:text-white">Sangguniang Kabataan</h4>
                        <p class="text-[11px] text-slate-500 mt-1">16 Barangay Councils</p>
                    </div>
                    <!-- Entity 4: PESO -->
                    <div class="p-4 bg-white dark:bg-slate-800 rounded-xl border border-slate-200/80 dark:border-slate-700 shadow-sm flex flex-col items-center">
                        <span class="material-symbols-outlined text-3xl text-emerald-700 dark:text-emerald-400 mb-1">work</span>
                        <h4 class="text-sm font-bold text-slate-900 dark:text-white">PESO Panaon</h4>
                        <p class="text-[11px] text-slate-500 mt-1">Employment &amp; Jobs</p>
                    </div>
                    <!-- Entity 5: TESDA -->
                    <div class="p-4 bg-white dark:bg-slate-800 rounded-xl border border-slate-200/80 dark:border-slate-700 shadow-sm flex flex-col items-center col-span-2 sm:col-span-1">
                        <span class="material-symbols-outlined text-3xl text-amber-600 dark:text-amber-400 mb-1">school</span>
                        <h4 class="text-sm font-bold text-slate-900 dark:text-white">TESDA</h4>
                        <p class="text-[11px] text-slate-500 mt-1">Vocational Upskilling</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- REIMAGINED INTERACTIVE "HOW IT WORKS" SECTION -->
        <section id="how-it-works" class="w-full py-24 bg-gradient-to-b from-surface via-white dark:via-slate-900 to-surface relative overflow-hidden"
            x-data="{
                activeStep: 1,
                steps: [
                    { id: 1, title: 'Profile Registration', icon: 'person_add', subtitle: 'Digital Profiling & Skill Cataloging' },
                    { id: 2, title: 'SK Verification', icon: 'verified_user', subtitle: 'Barangay Residency Validation' },
                    { id: 3, title: '8-Factor Matching', icon: 'psychology', subtitle: 'Deterministic & Semantic Engine' },
                    { id: 4, title: 'Review & Apply', icon: 'touch_app', subtitle: 'One-Click Slot Reservation' },
                    { id: 5, title: 'Updates & Placement', icon: 'sms', subtitle: 'Semaphore Alerts & Direct Tracking' }
                ]
            }">

            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <!-- Section Header -->
                <div class="text-center max-w-3xl mx-auto mb-16" data-aos="fade-up">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider text-primary bg-primary/10 mb-3">
                        Seamless Civic Journey
                    </span>
                    <h2 class="font-headline font-extrabold text-3xl sm:text-4xl text-slate-900 dark:text-white tracking-tight">
                        How the <span class="grad-text">Panaon Youth Portal Works</span>
                    </h2>
                    <p class="text-slate-600 dark:text-slate-300 text-base sm:text-lg mt-4 leading-relaxed">
                        A structured, transparent pathway connecting every Katipunan ng Kabataan constituent in Panaon to verified government programs and verified employment.
                    </p>
                </div>

                <!-- Interactive 5-Step Progress Bar (Desktop & Tablet) -->
                <div class="hidden md:grid grid-cols-5 gap-3 mb-12 relative" data-aos="fade-up">
                    <template x-for="step in steps" :key="step.id">
                        <button type="button" @click="activeStep = step.id"
                            :class="activeStep === step.id ? 'bg-primary text-white shadow-lg ring-2 ring-primary/40 -translate-y-1' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700'"
                            class="p-4 rounded-2xl step-transition text-left flex flex-col justify-between h-28 relative overflow-hidden">
                            <div class="flex items-center justify-between w-full">
                                <span class="material-symbols-outlined text-2xl" x-text="step.icon"></span>
                                <span class="text-xs font-black opacity-60" x-text="'0' + step.id"></span>
                            </div>
                            <div>
                                <p class="text-xs font-bold leading-tight" x-text="step.title"></p>
                                <p class="text-[10px] opacity-75 truncate mt-0.5" x-text="step.subtitle"></p>
                            </div>
                        </button>
                    </template>
                </div>

                <!-- Step Content Container: Two Column Interactive Preview -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center bg-white dark:bg-slate-800/90 rounded-3xl p-6 sm:p-10 border border-slate-200/80 dark:border-slate-700 shadow-xl" data-aos="fade-up" data-aos-delay="100">
                    
                    <!-- Left Column: Detailed Step Explanation & Actions -->
                    <div class="lg:col-span-7 space-y-6">
                        <!-- Step 1 Details -->
                        <div x-show="activeStep === 1" class="space-y-4">
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-extrabold text-blue-700 bg-blue-100 dark:bg-blue-900/40 dark:text-blue-300">
                                <span>Step 01</span> • <span>Initial Registration</span>
                            </div>
                            <h3 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Register Your Official Katipunan ng Kabataan Profile
                            </h3>
                            <p class="text-slate-600 dark:text-slate-300 text-sm sm:text-base leading-relaxed">
                                Sign up with your official full name, birthdate, and contact phone number. Select your designated barangay from the 16 barangays of Panaon, and input your educational attainment, primary skill (e.g. Culinary, Automotive, Carpentry, ICT), additional skills, and career interests.
                            </p>
                            <ul class="space-y-2.5 text-sm text-slate-700 dark:text-slate-300 pt-2">
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-primary text-base mt-0.5">check_circle</span>
                                    <span>Supports both In-School and Out-of-School Youth (OSY) profiling.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-primary text-base mt-0.5">check_circle</span>
                                    <span>Upload residency proof or government ID for fast verification.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-primary text-base mt-0.5">check_circle</span>
                                    <span>Ensures accurate contact data for SMS and push notifications.</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Step 2 Details -->
                        <div x-show="activeStep === 2" class="space-y-4" style="display: none;">
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-extrabold text-purple-700 bg-purple-100 dark:bg-purple-900/40 dark:text-purple-300">
                                <span>Step 02</span> • <span>Community Integrity</span>
                            </div>
                            <h3 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Barangay SK Chairman Residency Verification
                            </h3>
                            <p class="text-slate-600 dark:text-slate-300 text-sm sm:text-base leading-relaxed">
                                To protect local municipal allocations, each submitted profile is routed to the respective Barangay SK Chairman. The SK Chairman verifies your identity and barangay residency directly on their secure portal dashboard before approving your account.
                            </p>
                            <ul class="space-y-2.5 text-sm text-slate-700 dark:text-slate-300 pt-2">
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-purple-600 text-base mt-0.5">verified</span>
                                    <span>Prevents ghost applicants and protects local slots for genuine residents.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-purple-600 text-base mt-0.5">verified</span>
                                    <span>SK Chairmen can attach remarks or request corrections if data is missing.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-purple-600 text-base mt-0.5">verified</span>
                                    <span>Instant approval activates full access to apply for jobs and training.</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Step 3 Details -->
                        <div x-show="activeStep === 3" class="space-y-4" style="display: none;">
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-extrabold text-indigo-700 bg-indigo-100 dark:bg-indigo-900/40 dark:text-indigo-300">
                                <span>Step 03</span> • <span>Intelligent Scoring</span>
                            </div>
                            <h3 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Automated 8-Factor Deterministic &amp; AI Matching
                            </h3>
                            <p class="text-slate-600 dark:text-slate-300 text-sm sm:text-base leading-relaxed">
                                Our platform evaluates your verified profile against every open opportunity using an objective 8-factor formula weighted equally at 12.5% per factor. The system incorporates Gemini AI semantic equivalence and a smart learned vocational dictionary to recognize skill synonyms. If AI is temporarily unavailable, our smart fallback operates seamlessly and automatically re-evaluates matches once AI connectivity is restored.
                            </p>
                            <ul class="space-y-2.5 text-sm text-slate-700 dark:text-slate-300 pt-2">
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-indigo-600 text-base mt-0.5">analytics</span>
                                    <span>Scores Required Skills, Profile Relevance, Education, Course, Experience, Verified Certificates, Employment Schedule, and Age.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-indigo-600 text-base mt-0.5">psychology</span>
                                    <span>Uses AI semantic understanding with a persistent learned dictionary that gets smarter over time.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-indigo-600 text-base mt-0.5">verified_user</span>
                                    <span>Includes explicit statutory age validation (15–30) and transparent percentage contribution for each factor.</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Step 4 Details -->
                        <div x-show="activeStep === 4" class="space-y-4" style="display: none;">
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-extrabold text-emerald-700 bg-emerald-100 dark:bg-emerald-900/40 dark:text-emerald-300">
                                <span>Step 04</span> • <span>Direct Action</span>
                            </div>
                            <h3 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Explore Ranked Matches &amp; Apply in One Click
                            </h3>
                            <p class="text-slate-600 dark:text-slate-300 text-sm sm:text-base leading-relaxed">
                                Review your opportunities sorted by match score. Inspect detailed requirements, compensation or training allowances, duration, certification details, and live remaining slots (e.g., 15 available slots out of 20). Apply directly with zero paperwork.
                            </p>
                            <ul class="space-y-2.5 text-sm text-slate-700 dark:text-slate-300 pt-2">
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-emerald-600 text-base mt-0.5">check_circle</span>
                                    <span>Live slot counter updates in real time as candidates are accepted.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-emerald-600 text-base mt-0.5">check_circle</span>
                                    <span>Prevents duplicate applications while allowing easy cancellation if needed.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-emerald-600 text-base mt-0.5">check_circle</span>
                                    <span>Opportunity details modal allows inspecting all required qualifications.</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Step 5 Details -->
                        <div x-show="activeStep === 5" class="space-y-4" style="display: none;">
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-extrabold text-amber-700 bg-amber-100 dark:bg-amber-900/40 dark:text-amber-300">
                                <span>Step 05</span> • <span>Placement &amp; Completion</span>
                            </div>
                            <h3 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Direct Semaphore SMS Notifications &amp; Status Tracking
                            </h3>
                            <p class="text-slate-600 dark:text-slate-300 text-sm sm:text-base leading-relaxed">
                                You do not have to check the site endlessly. When PESO or TESDA reviews your application, you receive instant SMS text alerts directly on your mobile phone via Semaphore, in addition to web push notifications and in-app status updates.
                            </p>
                            <ul class="space-y-2.5 text-sm text-slate-700 dark:text-slate-300 pt-2">
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-amber-600 text-base mt-0.5">sms</span>
                                    <span>Receive official SMS alerts without requiring active mobile data.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-amber-600 text-base mt-0.5">sms</span>
                                    <span>Track your application lifecycle: Pending → Accepted → Hired / In Training.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="material-symbols-outlined text-amber-600 text-base mt-0.5">sms</span>
                                    <span>Earn official TESDA certificates or begin your verified employment.</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Mobile Step Indicator & Navigation Buttons -->
                        <div class="flex items-center justify-between pt-6 border-t border-slate-100 dark:border-slate-700/60">
                            <button type="button" @click="activeStep = activeStep > 1 ? activeStep - 1 : 5"
                                class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 transition-colors flex items-center gap-1">
                                <span class="material-symbols-outlined text-base">arrow_back</span> Previous
                            </button>
                            <div class="flex items-center gap-1.5 md:hidden">
                                <template x-for="i in 5" :key="i">
                                    <button @click="activeStep = i" class="w-2.5 h-2.5 rounded-full transition-all"
                                        :class="activeStep === i ? 'bg-primary w-6' : 'bg-slate-300 dark:bg-slate-600'"></button>
                                </template>
                            </div>
                            <button type="button" @click="activeStep = activeStep < 5 ? activeStep + 1 : 1"
                                class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-primary hover:bg-primary-container transition-colors flex items-center gap-1">
                                Next Step <span class="material-symbols-outlined text-base">arrow_forward</span>
                            </button>
                        </div>
                    </div>

                    <!-- Right Column: Simulated Live UI Visual Preview -->
                    <div class="lg:col-span-5 bg-slate-50 dark:bg-slate-900 p-5 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-inner flex flex-col justify-center min-h-[340px]">
                        
                        <!-- Visual Preview for Step 1 -->
                        <div x-show="activeStep === 1" class="space-y-4">
                            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                                <div class="flex items-center gap-2">
                                    <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs">RK</div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-900 dark:text-white">Rey Mark Santos</p>
                                        <p class="text-[10px] text-slate-500">Barangay Poblacion, Panaon</p>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800">Pending SK</span>
                            </div>
                            <div class="space-y-2 text-xs">
                                <div class="flex justify-between text-slate-600 dark:text-slate-400">
                                    <span>Age &amp; Status:</span>
                                    <span class="font-semibold text-slate-800 dark:text-slate-200">21 yrs • Out-of-School Youth</span>
                                </div>
                                <div class="flex justify-between text-slate-600 dark:text-slate-400">
                                    <span>Education:</span>
                                    <span class="font-semibold text-slate-800 dark:text-slate-200">High School Graduate</span>
                                </div>
                                <div class="flex justify-between text-slate-600 dark:text-slate-400">
                                    <span>Primary Skill:</span>
                                    <span class="font-semibold text-blue-600 dark:text-blue-400">Welding / Fabrication</span>
                                </div>
                            </div>
                            <div class="pt-2">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">Registered Skill Tags</p>
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md text-[11px] font-medium text-slate-700 dark:text-slate-300">#SMAW</span>
                                    <span class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md text-[11px] font-medium text-slate-700 dark:text-slate-300">#MetalWork</span>
                                    <span class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md text-[11px] font-medium text-slate-700 dark:text-slate-300">#Automotive</span>
                                </div>
                            </div>
                        </div>

                        <!-- Visual Preview for Step 2 -->
                        <div x-show="activeStep === 2" class="space-y-4" style="display: none;">
                            <div class="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 rounded-xl text-center">
                                <span class="material-symbols-outlined text-4xl text-emerald-600 mb-1">verified</span>
                                <h4 class="text-sm font-bold text-emerald-950 dark:text-emerald-200">Barangay SK Verification Confirmed</h4>
                                <p class="text-xs text-emerald-800 dark:text-emerald-300 mt-1">Validated by SK Chairman • Barangay Poblacion</p>
                            </div>
                            <div class="p-3 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 text-xs space-y-1.5">
                                <div class="flex justify-between">
                                    <span class="text-slate-500">Registry ID:</span>
                                    <span class="font-mono font-bold text-slate-800 dark:text-slate-200">PAN-POB-2026-0042</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-500">Verification Status:</span>
                                    <span class="font-bold text-emerald-600">Verified &amp; Eligible</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-500">Municipal Scope:</span>
                                    <span class="text-slate-700 dark:text-slate-300">Panaon, Misamis Occidental</span>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-500 text-center italic">Account unlocked for immediate job applications and training enrollment.</p>
                        </div>

                        <!-- Visual Preview for Step 3 -->
                        <div x-show="activeStep === 3" class="space-y-3" style="display: none;">
                            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2">
                                <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Match Compatibility</span>
                                <span class="text-base font-black text-blue-900 dark:text-blue-300">88% Score</span>
                            </div>
                            <div class="space-y-2 text-xs">
                                <div>
                                    <div class="flex justify-between text-slate-600 dark:text-slate-400 mb-1">
                                        <span>Required Skills (12.5%)</span>
                                        <span class="font-bold text-emerald-600">100% Match</span>
                                    </div>
                                    <div class="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-emerald-500 h-full w-full"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-slate-600 dark:text-slate-400 mb-1">
                                        <span>Profile Relevance (12.5%)</span>
                                        <span class="font-bold text-blue-600">80% Match</span>
                                    </div>
                                    <div class="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-blue-500 h-full w-[80%]"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-slate-600 dark:text-slate-400 mb-1">
                                        <span>Education Level (12.5%)</span>
                                        <span class="font-bold text-emerald-600">100% Meets</span>
                                    </div>
                                    <div class="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-emerald-500 h-full w-full"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-slate-600 dark:text-slate-400 mb-1">
                                        <span>Age Range 18–25 (12.5%)</span>
                                        <span class="font-bold text-emerald-600">100% Qualified</span>
                                    </div>
                                    <div class="w-full bg-slate-200 dark:bg-slate-700 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-emerald-500 h-full w-full"></div>
                                    </div>
                                </div>
                            </div>
                            <p class="text-[10px] text-slate-400 text-center pt-1">Equal weighting across all 8 fixed parameters.</p>
                        </div>

                        <!-- Visual Preview for Step 4 -->
                        <div x-show="activeStep === 4" class="space-y-3" style="display: none;">
                            <div class="p-3.5 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 space-y-2">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400">TESDA Program</span>
                                        <h4 class="text-xs font-bold text-slate-900 dark:text-white mt-0.5">Shielded Metal Arc Welding NC II</h4>
                                    </div>
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-green-100 text-green-800">Open</span>
                                </div>
                                <div class="grid grid-cols-2 gap-2 text-[11px] pt-1 border-t border-slate-100 dark:border-slate-700/60">
                                    <div>
                                        <span class="text-slate-500">Slots Remaining:</span>
                                        <p class="font-bold text-slate-800 dark:text-slate-200">14 available</p>
                                    </div>
                                    <div>
                                        <span class="text-slate-500">Training Duration:</span>
                                        <p class="font-bold text-slate-800 dark:text-slate-200">268 Hours</p>
                                    </div>
                                </div>
                                <button type="button" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg text-xs flex items-center justify-center gap-1.5 shadow-sm mt-2">
                                    <span class="material-symbols-outlined text-sm">send</span> One-Click Apply
                                </button>
                            </div>
                        </div>

                        <!-- Visual Preview for Step 5 -->
                        <div x-show="activeStep === 5" class="space-y-3" style="display: none;">
                            <div class="p-4 bg-slate-900 text-white rounded-2xl border border-slate-800 shadow-lg space-y-3">
                                <div class="flex items-center gap-2 border-b border-slate-800 pb-2">
                                    <span class="material-symbols-outlined text-emerald-400 text-lg">sms</span>
                                    <span class="text-xs font-bold font-mono">SEMAPHORE SMS ALERT</span>
                                </div>
                                <div class="bg-slate-800 p-3 rounded-xl text-xs space-y-1">
                                    <p class="font-bold text-blue-300">PanaonYouthPortal:</p>
                                    <p class="text-slate-200 text-[11px] leading-relaxed">
                                        Congratulations Rey Mark! Your application for Shielded Metal Arc Welding NC II has been accepted by TESDA. Orientation is on Monday at the Municipal Center.
                                    </p>
                                </div>
                                <div class="flex items-center justify-between text-[10px] text-slate-400">
                                    <span>Delivered to registered mobile</span>
                                    <span class="text-emerald-400 font-bold">● SMS Sent</span>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </section>

        <!-- 8-FACTOR MATCHING ENGINE EXPLAINER -->
        <section id="matching-system" class="w-full py-20 bg-surface border-y border-slate-200/80 dark:border-slate-800">
            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <div class="text-center max-w-3xl mx-auto mb-16" data-aos="fade-up">
                    <span class="text-xs font-bold text-primary uppercase tracking-widest bg-primary/10 px-3 py-1 rounded-full">
                        Transparent Compatibility
                    </span>
                    <h2 class="font-headline font-extrabold text-3xl sm:text-4xl text-slate-900 dark:text-white mt-3 tracking-tight">
                        The 8-Factor Objective Matching Engine
                    </h2>
                    <p class="text-slate-600 dark:text-slate-300 text-base mt-4 leading-relaxed">
                        Every job opportunity is evaluated objectively across 8 standardized qualification areas (12.5% each). Powered by Gemini AI with a smart learned vocational dictionary fallback and automatic re-scoring.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6" data-aos="fade-up" data-aos-delay="100">
                    <!-- Factor 1 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-blue-700 dark:text-blue-400">build</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-900/50 text-blue-800 dark:text-blue-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Required Skills</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Direct comparison between your profile skills and employer requirements, supported by AI semantic matching and learned vocational synonyms.</p>
                    </div>

                    <!-- Factor 2 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-purple-700 dark:text-purple-400">psychology</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-purple-100 dark:bg-purple-900/50 text-purple-800 dark:text-purple-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Profile Relevance</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">AI semantic analysis checking how your skills and interests relate to the job description without penalizing multi-skilled youth.</p>
                    </div>

                    <!-- Factor 3 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-indigo-700 dark:text-indigo-400">school</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-800 dark:text-indigo-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Education Level</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Verifies whether your educational attainment meets or exceeds the minimum educational threshold.</p>
                    </div>

                    <!-- Factor 4 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-emerald-700 dark:text-emerald-400">menu_book</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-800 dark:text-emerald-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Course / Field of Study</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Checks field alignment with specific vocational tracks, certifications, or degree requirements.</p>
                    </div>

                    <!-- Factor 5 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-amber-700 dark:text-amber-400">badge</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-900/50 text-amber-800 dark:text-amber-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Certificates &amp; Licenses</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Awards match score for verified occupational qualifications and certificates (TESDA NC-II, driver's licenses, or professional credentials).</p>
                    </div>

                    <!-- Factor 6 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-teal-700 dark:text-teal-400">history</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-teal-100 dark:bg-teal-900/50 text-teal-800 dark:text-teal-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Years of Experience</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Evaluates past work experience proportionally against employer expectations (entry-level listings require 0 years).</p>
                    </div>

                    <!-- Factor 7 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-sky-700 dark:text-sky-400">schedule</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-sky-100 dark:bg-sky-900/50 text-sky-800 dark:text-sky-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Employment Type</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Matches full-time, part-time, seasonal, or internship preferences with the listing schedule.</p>
                    </div>

                    <!-- Factor 8 -->
                    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm tilt-card">
                        <div class="flex items-center justify-between mb-4">
                            <span class="material-symbols-outlined text-3xl text-rose-700 dark:text-rose-400">cake</span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-900/50 text-rose-800 dark:text-rose-300">12.5%</span>
                        </div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white mb-1.5">Age Range</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">Dynamic calculation from your birthdate against statutory Katipunan ng Kabataan boundaries (15–30), with automatic alerts and penalties for underage applicants.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- OPPORTUNITY TRACKS (PESO VS TESDA) -->
        <section id="opportunity-tracks" class="w-full py-24 bg-gradient-to-b from-surface via-blue-50/50 dark:via-slate-900/40 to-surface relative">
            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <div class="text-center max-w-3xl mx-auto mb-16" data-aos="fade-up">
                    <span class="text-xs font-bold text-primary uppercase tracking-widest bg-primary/10 px-3 py-1 rounded-full">
                        Opportunity Pathways
                    </span>
                    <h2 class="font-headline font-extrabold text-3xl sm:text-4xl text-slate-900 dark:text-white mt-3 tracking-tight">
                        Two Opportunity Pathways for Panaon Youth
                    </h2>
                    <p class="text-slate-600 dark:text-slate-300 text-base mt-4 leading-relaxed">
                        Explore two dedicated channels: local employment opportunities coordinated through PESO Panaon and technical-vocational training programs administered by TESDA.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 lg:gap-12" data-aos="fade-up" data-aos-delay="100">
                    <!-- PESO Employment Track -->
                    <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 border border-slate-200 dark:border-slate-700 shadow-md tilt-card flex flex-col justify-between">
                        <div>
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-14 h-14 rounded-2xl bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 flex items-center justify-center">
                                    <span class="material-symbols-outlined text-3xl">work</span>
                                </div>
                                <div>
                                    <span class="text-xs font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">Employment Channel</span>
                                    <h3 class="text-2xl font-extrabold text-slate-900 dark:text-white">PESO Job Opportunities</h3>
                                </div>
                            </div>
                            <p class="text-slate-600 dark:text-slate-300 text-sm leading-relaxed mb-6">
                                Coordinated by the Public Employment Service Office (PESO). Verified job vacancies, seasonal work, and entry-level positions with legitimate businesses and government offices.
                            </p>
                            <ul class="space-y-3 text-xs sm:text-sm text-slate-700 dark:text-slate-300 mb-8">
                                <li class="flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-emerald-600 text-base">check_circle</span>
                                    <span>Verified compensation, work schedules, and benefit packages.</span>
                                </li>
                                <li class="flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-emerald-600 text-base">check_circle</span>
                                    <span>Direct recruitment and interview scheduling through portal updates.</span>
                                </li>
                                <li class="flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-emerald-600 text-base">check_circle</span>
                                    <span>Protected under statutory labor standards.</span>
                                </li>
                            </ul>
                        </div>
                        <button type="button"
                            @click="openOpportunitiesModal('jobs')"
                            class="w-full py-3.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-center text-sm transition-all shadow-md hover:shadow-lg flex items-center justify-center gap-2 cursor-pointer group">
                            <span>Browse PESO Openings</span>
                            <?php if (count($pesoJobs) > 0): ?>
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-black bg-white/20 group-hover:bg-white/30 rounded-full transition-colors">
                                    <?= count($pesoJobs) ?> available
                                </span>
                            <?php endif; ?>
                            <span class="material-symbols-outlined text-base group-hover:translate-x-0.5 transition-transform">arrow_forward</span>
                        </button>
                    </div>

                    <!-- TESDA Vocational Training Track -->
                    <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 border border-slate-200 dark:border-slate-700 shadow-md tilt-card flex flex-col justify-between">
                        <div>
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-14 h-14 rounded-2xl bg-indigo-100 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-400 flex items-center justify-center">
                                    <span class="material-symbols-outlined text-3xl">school</span>
                                </div>
                                <div>
                                    <span class="text-xs font-bold text-indigo-700 dark:text-indigo-400 uppercase tracking-wider">Skills Upskilling Channel</span>
                                    <h3 class="text-2xl font-extrabold text-slate-900 dark:text-white">TESDA Training Programs</h3>
                                </div>
                            </div>
                            <p class="text-slate-600 dark:text-slate-300 text-sm leading-relaxed mb-6">
                                Certified technical-vocational training courses administered by TESDA. Build hands-on competencies in electrical, welding, agriculture, hospitality, and ICT to earn National Certifications (NC).
                            </p>
                            <ul class="space-y-3 text-xs sm:text-sm text-slate-700 dark:text-slate-300 mb-8">
                                <li class="flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-indigo-600 text-base">check_circle</span>
                                    <span>100% tuition-free vocational courses with potential training allowances.</span>
                                </li>
                                <li class="flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-indigo-600 text-base">check_circle</span>
                                    <span>Prepares youth for recognized TESDA NC I &amp; NC II assessments.</span>
                                </li>
                                <li class="flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-indigo-600 text-base">check_circle</span>
                                    <span>Ideal for Out-of-School Youth seeking fast-track livelihood skills.</span>
                                </li>
                            </ul>
                        </div>
                        <button type="button"
                            @click="openOpportunitiesModal('training')"
                            class="w-full py-3.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-center text-sm transition-all shadow-md hover:shadow-lg flex items-center justify-center gap-2 cursor-pointer group">
                            <span>Explore TESDA Programs</span>
                            <?php if (count($tesdaPrograms) > 0): ?>
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-black bg-white/20 group-hover:bg-white/30 rounded-full transition-colors">
                                    <?= count($tesdaPrograms) ?> available
                                </span>
                            <?php endif; ?>
                            <span class="material-symbols-outlined text-base group-hover:translate-x-0.5 transition-transform">arrow_forward</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- LIVE AVAILABLE OPPORTUNITIES DIRECTORY SECTION -->
        <section id="available-opportunities" hidden class="w-full py-20 bg-slate-50 dark:bg-slate-900/60 border-t border-slate-200/80 dark:border-slate-800">
            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <!-- Section Header -->
                <div class="text-center max-w-3xl mx-auto mb-12" data-aos="fade-up">
                    <span class="text-xs font-bold text-primary uppercase tracking-widest bg-primary/10 px-3 py-1 rounded-full">
                        Live Opportunities Directory
                    </span>
                    <h2 class="font-headline font-extrabold text-3xl sm:text-4xl text-slate-900 dark:text-white mt-3 tracking-tight">
                        Current Openings for Panaon Youth
                    </h2>
                    <p class="text-slate-600 dark:text-slate-300 text-base mt-3 leading-relaxed">
                        Verified employment vacancies from PESO Panaon and accredited vocational courses from TESDA. Explore requirements and match with available openings.
                    </p>
                </div>

                <!-- Category Tabs & Quick Search -->
                <div class="flex flex-col md:flex-row items-center justify-between gap-4 mb-8" data-aos="fade-up" data-aos-delay="50">
                    <!-- Filters -->
                    <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                        <button type="button"
                            @click="opportunityFilter = 'all'"
                            :class="opportunityFilter === 'all' ? 'bg-primary text-white shadow-md' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
                            class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold transition-all flex items-center gap-2">
                            <span>All Openings</span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-black" :class="opportunityFilter === 'all' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300'">
                                <?= count($openOpportunities) ?>
                            </span>
                        </button>
                        <button type="button"
                            @click="opportunityFilter = 'jobs'"
                            :class="opportunityFilter === 'jobs' ? 'bg-emerald-600 text-white shadow-md' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
                            class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold transition-all flex items-center gap-2">
                            <span class="material-symbols-outlined text-base">work</span>
                            <span>PESO Jobs</span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-black" :class="opportunityFilter === 'jobs' ? 'bg-white/20 text-white' : 'bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300'">
                                <?= count($pesoJobs) ?>
                            </span>
                        </button>
                        <button type="button"
                            @click="opportunityFilter = 'training'"
                            :class="opportunityFilter === 'training' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
                            class="px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold transition-all flex items-center gap-2">
                            <span class="material-symbols-outlined text-base">school</span>
                            <span>TESDA Programs</span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-black" :class="opportunityFilter === 'training' ? 'bg-white/20 text-white' : 'bg-indigo-100 dark:bg-indigo-950 text-indigo-800 dark:text-indigo-300'">
                                <?= count($tesdaPrograms) ?>
                            </span>
                        </button>
                    </div>

                    <!-- Search Input -->
                    <div class="relative w-full md:w-80">
                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xl">search</span>
                        <input type="text"
                            x-model="searchQuery"
                            placeholder="Search by title, skill, or location..."
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-xs sm:text-sm placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-all">
                        <button type="button" x-show="searchQuery" @click="searchQuery = ''" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <span class="material-symbols-outlined text-base">cancel</span>
                        </button>
                    </div>
                </div>

                <!-- Opportunities Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" data-aos="fade-up" data-aos-delay="100">
                    <template x-for="opp in filteredOpportunities" :key="opp.id">
                        <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 flex flex-col justify-between hover:shadow-lg transition-all">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-3">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                                        :class="opp.type === 'Job Opening' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'">
                                        <span class="material-symbols-outlined text-[13px]" x-text="opp.type === 'Job Opening' ? 'work' : 'school'"></span>
                                        <span x-text="opp.type === 'Job Opening' ? 'PESO Job' : 'TESDA Training'"></span>
                                    </span>
                                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        <span>Open</span>
                                    </span>
                                </div>

                                <h3 class="text-lg font-bold text-slate-900 dark:text-white line-clamp-1 mb-1" x-text="opp.title"></h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium mb-3 flex items-center gap-1 truncate">
                                    <span class="material-symbols-outlined text-xs">apartment</span>
                                    <span x-text="opp.provider_name || opp.training_provider || 'Municipal Government of Panaon'"></span>
                                </p>

                                <div class="space-y-1.5 mb-4 text-xs text-slate-600 dark:text-slate-300">
                                    <div class="flex items-center gap-2">
                                        <span class="material-symbols-outlined text-sm text-slate-400">location_on</span>
                                        <span class="truncate" x-text="opp.location || 'Panaon, Misamis Occidental'"></span>
                                    </div>
                                    <div class="flex items-center gap-2" x-show="opp.compensation">
                                        <span class="material-symbols-outlined text-sm text-slate-400">payments</span>
                                        <span class="font-semibold text-slate-800 dark:text-slate-200" x-text="opp.compensation"></span>
                                    </div>
                                    <div class="flex items-center gap-2" x-show="!opp.compensation && opp.type !== 'Job Opening'">
                                        <span class="material-symbols-outlined text-sm text-slate-400">school</span>
                                        <span class="font-semibold text-indigo-600 dark:text-indigo-400">100% Tuition-Free / TESDA</span>
                                    </div>
                                    <div class="flex items-center gap-2" x-show="opp.total_slots">
                                        <span class="material-symbols-outlined text-sm text-slate-400">group</span>
                                        <span x-text="(opp.total_slots || 0) + ' Total Available Slots'"></span>
                                    </div>
                                    <div class="flex items-center gap-2" x-show="opp.deadline">
                                        <span class="material-symbols-outlined text-sm text-slate-400">event</span>
                                        <span x-text="'Deadline: ' + opp.deadline"></span>
                                    </div>
                                </div>

                                <!-- Skills tags -->
                                <div class="flex flex-wrap gap-1.5 mb-5" x-show="opp.required_skills && opp.required_skills.length > 0">
                                    <template x-for="(skill, idx) in (opp.required_skills || []).slice(0, 3)" :key="idx">
                                        <span class="px-2 py-0.5 bg-slate-100 dark:bg-slate-700/60 text-slate-700 dark:text-slate-300 rounded text-[10px] font-semibold" x-text="skill"></span>
                                    </template>
                                    <span x-show="opp.required_skills && opp.required_skills.length > 3" class="px-2 py-0.5 text-slate-400 text-[10px]" x-text="'+' + (opp.required_skills.length - 3) + ' more'"></span>
                                </div>
                            </div>

                            <button type="button"
                                @click="viewOpportunity(opp)"
                                class="w-full py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-primary text-slate-800 dark:text-slate-200 hover:text-primary dark:hover:text-primary font-bold text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer">
                                <span>Inspect Requirements &amp; Apply</span>
                                <span class="material-symbols-outlined text-sm">open_in_new</span>
                            </button>
                        </div>
                    </template>
                </div>

                <!-- Empty State -->
                <div x-show="filteredOpportunities.length === 0" class="text-center py-16 bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 p-8">
                    <div class="w-16 h-16 mx-auto rounded-2xl bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 flex items-center justify-center mb-4">
                        <span class="material-symbols-outlined text-3xl">search_off</span>
                    </div>
                    <h3 class="text-xl font-bold text-slate-900 dark:text-white mb-2">No Matching Opportunities Found</h3>
                    <p class="text-sm text-slate-600 dark:text-slate-400 max-w-md mx-auto mb-6">
                        No active openings match your current filter. Clear your search or create your verified youth profile to receive automatic SMS alerts when new opportunities are listed.
                    </p>
                    <div class="flex items-center justify-center gap-3">
                        <button type="button" @click="searchQuery = ''; opportunityFilter = 'all'" class="px-4 py-2 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold rounded-xl text-xs">
                            Clear Search
                        </button>
                        <a href="pages/youth-signup.php" class="px-4 py-2 bg-primary hover:bg-primary-container text-white font-bold rounded-xl text-xs shadow">
                            Register Youth Profile
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- YOUTH PARTICIPATION PATHWAYS (IN-SCHOOL & OUT-OF-SCHOOL YOUTH) -->
        <section class="w-full py-20 bg-surface border-t border-slate-200/80 dark:border-slate-800">
            <div class="max-w-7xl mx-auto px-6 lg:px-12">
                <div class="text-center max-w-3xl mx-auto mb-14" data-aos="fade-up">
                    <span class="text-xs font-bold text-primary uppercase tracking-widest bg-primary/10 px-3 py-1 rounded-full">Katipunan ng Kabataan</span>
                    <h2 class="font-headline font-extrabold text-3xl sm:text-4xl text-slate-900 dark:text-white mt-3 tracking-tight">
                        Serving Every Youth in Panaon
                    </h2>
                    <p class="text-slate-600 dark:text-slate-300 text-base mt-3 leading-relaxed">
                        Under Republic Act 10742, our municipal profiling system supports both in-school students and out-of-school youth with specialized program pathways.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <!-- Pathway 1: In-School Youth & Students -->
                    <div class="p-8 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm tilt-card flex flex-col justify-between" data-aos="fade-right">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-blue-100 dark:bg-blue-950/60 text-blue-700 dark:text-blue-400 flex items-center justify-center mb-6">
                                <span class="material-symbols-outlined text-3xl">school</span>
                            </div>
                            <span class="text-xs font-bold text-blue-700 dark:text-blue-400 uppercase tracking-wider">Student &amp; Academic Pathway</span>
                            <h3 class="text-2xl font-extrabold text-slate-900 dark:text-white mt-1 mb-3">In-School Youth (Students)</h3>
                            <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed mb-6">
                                Connect with verified government internships, leadership seminars, municipal scholarship broadcasts, and skills workshops to prepare for your professional career while completing your studies.
                            </p>
                            <ul class="space-y-2.5 text-xs sm:text-sm text-slate-700 dark:text-slate-300 mb-8">
                                <li class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-600 text-base">check_circle</span>
                                    <span>Municipal scholarship announcements and academic grants.</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-600 text-base">check_circle</span>
                                    <span>Part-time internship and student apprenticeship opportunities.</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-600 text-base">check_circle</span>
                                    <span>Leadership and civic engagement programs in your barangay.</span>
                                </li>
                            </ul>
                        </div>
                        <a href="pages/youth-signup.php" class="w-full py-3.5 bg-blue-700 hover:bg-blue-800 text-white font-bold rounded-xl text-center text-sm transition-all shadow-md flex items-center justify-center gap-2">
                            <span>Register as Student Youth</span>
                            <span class="material-symbols-outlined text-base">arrow_forward</span>
                        </a>
                    </div>

                    <!-- Pathway 2: Out-of-School Youth & Jobseekers -->
                    <div class="p-8 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm tilt-card flex flex-col justify-between" data-aos="fade-left">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-purple-100 dark:bg-purple-950/60 text-purple-700 dark:text-purple-400 flex items-center justify-center mb-6">
                                <span class="material-symbols-outlined text-3xl">handyman</span>
                            </div>
                            <span class="text-xs font-bold text-purple-700 dark:text-purple-400 uppercase tracking-wider">Livelihood &amp; Employment Pathway</span>
                            <h3 class="text-2xl font-extrabold text-slate-900 dark:text-white mt-1 mb-3">Out-of-School Youth (Jobseekers)</h3>
                            <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed mb-6">
                                Gain immediate access to free TESDA vocational training courses, earn National Certificates (NC-II), and match directly with open PESO job listings to achieve sustainable livelihood and employment.
                            </p>
                            <ul class="space-y-2.5 text-xs sm:text-sm text-slate-700 dark:text-slate-300 mb-8">
                                <li class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-purple-600 text-base">check_circle</span>
                                    <span>Fast-track technical skills training (Welding, Culinary, Automotive).</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-purple-600 text-base">check_circle</span>
                                    <span>Direct matching with verified wage jobs through PESO Panaon.</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-purple-600 text-base">check_circle</span>
                                    <span>Barangay SK assistance and training allowance eligibility.</span>
                                </li>
                            </ul>
                        </div>
                        <a href="pages/youth-signup.php" class="w-full py-3.5 bg-purple-700 hover:bg-purple-800 text-white font-bold rounded-xl text-center text-sm transition-all shadow-md flex items-center justify-center gap-2">
                            <span>Register as Jobseeker Youth</span>
                            <span class="material-symbols-outlined text-base">arrow_forward</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- FREQUENTLY ASKED QUESTIONS (ACCORDION) -->
        <section id="faq" class="w-full py-24 bg-white dark:bg-slate-900 border-t border-slate-200/80 dark:border-slate-800"
            x-data="{ activeFaq: null }">
            <div class="max-w-4xl mx-auto px-6 lg:px-12">
                <div class="text-center mb-16" data-aos="fade-up">
                    <span class="text-xs font-bold text-primary uppercase tracking-widest bg-primary/10 px-3 py-1 rounded-full">
                        Truthful Information
                    </span>
                    <h2 class="font-headline font-extrabold text-3xl sm:text-4xl text-slate-900 dark:text-white mt-3 tracking-tight">
                        Frequently Asked Questions
                    </h2>
                    <p class="text-slate-600 dark:text-slate-300 text-base mt-3">
                        Clear, factual answers about the Panaon Youth Profiling System and its public services.
                    </p>
                </div>

                <div class="space-y-4" data-aos="fade-up" data-aos-delay="100">
                    <!-- FAQ 1 -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden bg-slate-50 dark:bg-slate-800/60">
                        <button type="button" @click="activeFaq = activeFaq === 1 ? null : 1"
                            class="w-full p-5 text-left font-bold text-sm sm:text-base text-slate-900 dark:text-white flex items-center justify-between gap-4">
                            <span>Who is eligible to register in the portal?</span>
                            <span class="material-symbols-outlined transition-transform duration-200 text-slate-500"
                                :class="activeFaq === 1 ? 'rotate-180' : ''">expand_more</span>
                        </button>
                        <div x-show="activeFaq === 1" x-collapse class="px-5 pb-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-200/60 dark:border-slate-700/60 pt-3">
                            Any Filipino youth aged 15 to 30 years old residing in any of the 16 barangays of Panaon, Misamis Occidental is eligible. This includes Out-of-School Youth (OSY), In-School Youth, working youth, and youth with specific vocational qualifications as recognized by Republic Act 10742 (Sangguniang Kabataan Reform Act).
                        </div>
                    </div>

                    <!-- FAQ 2 -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden bg-slate-50 dark:bg-slate-800/60">
                        <button type="button" @click="activeFaq = activeFaq === 2 ? null : 2"
                            class="w-full p-5 text-left font-bold text-sm sm:text-base text-slate-900 dark:text-white flex items-center justify-between gap-4">
                            <span>Is there any registration fee or application charge?</span>
                            <span class="material-symbols-outlined transition-transform duration-200 text-slate-500"
                                :class="activeFaq === 2 ? 'rotate-180' : ''">expand_more</span>
                        </button>
                        <div x-show="activeFaq === 2" x-collapse class="px-5 pb-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-200/60 dark:border-slate-700/60 pt-3">
                            No. The Panaon Youth Profiling System is 100% free. It is an official public service funded and maintained by the Municipality of Panaon and the Sangguniang Kabataan. No fees are ever charged to youth for registering, matching, or applying to opportunities.
                        </div>
                    </div>

                    <!-- FAQ 3 -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden bg-slate-50 dark:bg-slate-800/60">
                        <button type="button" @click="activeFaq = activeFaq === 3 ? null : 3"
                            class="w-full p-5 text-left font-bold text-sm sm:text-base text-slate-900 dark:text-white flex items-center justify-between gap-4">
                            <span>Why must my profile be verified by my Barangay SK Chairman?</span>
                            <span class="material-symbols-outlined transition-transform duration-200 text-slate-500"
                                :class="activeFaq === 3 ? 'rotate-180' : ''">expand_more</span>
                        </button>
                        <div x-show="activeFaq === 3" x-collapse class="px-5 pb-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-200/60 dark:border-slate-700/60 pt-3">
                            Barangay SK verification ensures that all registered profiles represent real, legitimate residents of Panaon. This safeguards government subsidies, training slots, and local job vacancies exclusively for the youth of our community.
                        </div>
                    </div>

                    <!-- FAQ 4 -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden bg-slate-50 dark:bg-slate-800/60">
                        <button type="button" @click="activeFaq = activeFaq === 4 ? null : 4"
                            class="w-full p-5 text-left font-bold text-sm sm:text-base text-slate-900 dark:text-white flex items-center justify-between gap-4">
                            <span>How do I receive updates if I have limited mobile internet?</span>
                            <span class="material-symbols-outlined transition-transform duration-200 text-slate-500"
                                :class="activeFaq === 4 ? 'rotate-180' : ''">expand_more</span>
                        </button>
                        <div x-show="activeFaq === 4" x-collapse class="px-5 pb-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-200/60 dark:border-slate-700/60 pt-3">
                            The portal is equipped with direct SMS integration via Semaphore. When your SK Chairman approves your account, or when PESO or TESDA accepts your application, an automated text message is sent directly to your registered mobile phone number.
                        </div>
                    </div>

                    <!-- FAQ 5 -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden bg-slate-50 dark:bg-slate-800/60">
                        <button type="button" @click="activeFaq = activeFaq === 5 ? null : 5"
                            class="w-full p-5 text-left font-bold text-sm sm:text-base text-slate-900 dark:text-white flex items-center justify-between gap-4">
                            <span>How does the 8-Factor Match Score work?</span>
                            <span class="material-symbols-outlined transition-transform duration-200 text-slate-500"
                                :class="activeFaq === 5 ? 'rotate-180' : ''">expand_more</span>
                        </button>
                        <div x-show="activeFaq === 5" x-collapse class="px-5 pb-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-200/60 dark:border-slate-700/60 pt-3">
                            For every open job opportunity, the system calculates a score from 0% to 100% by evaluating eight fixed parameters equally (12.5% each): employer required skills, profile relevance (with AI semantic &amp; learned vocational dictionary support), educational level, field of study, verified certificates/licenses, experience, preferred employment type, and age qualification. If AI is temporarily unavailable, a smart learned dictionary matches synonyms, and profiles are automatically queued to re-evaluate once AI is reconnected. You can view the full transparent factor breakdown on any job card.
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ABOUT SECTION -->
        <section id="about" class="w-full py-24 bg-surface-container-low border-t border-slate-200/80 dark:border-slate-800">
            <div class="max-w-6xl mx-auto px-6">
                <div class="max-w-3xl mx-auto text-center mb-14" data-aos="fade-up">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-primary mb-4">About the platform</p>
                    <h2 class="font-display font-black text-3xl sm:text-4xl md:text-5xl tracking-tight text-slate-900 dark:text-white mb-6">
                        Connecting young people with a <span class="text-primary">clearer next step.</span>
                    </h2>
                    <p class="text-base sm:text-lg leading-relaxed text-slate-600 dark:text-slate-300">
                        The Panaon Youth Portal helps profile and support the broader youth population of Panaon, including out-of-school youth, regular youth, job-seekers, and learners.
                    </p>
                </div>

                <div class="grid gap-6 md:grid-cols-3">
                    <article class="rounded-2xl border-t-4 border-primary bg-white dark:bg-slate-900 p-8 shadow-sm" data-aos="fade-up">
                        <div class="w-12 h-12 rounded-full bg-blue-50 dark:bg-blue-950/40 text-primary flex items-center justify-center mb-5">
                            <span class="material-symbols-outlined">person</span>
                        </div>
                        <h3 class="font-bold text-xl text-slate-900 dark:text-white mb-3">Youth first</h3>
                        <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Youth profiles record skills, interests, education, location, and goals to support discovery and follow-up.
                        </p>
                    </article>

                    <article class="rounded-2xl border-t-4 border-violet-500 bg-white dark:bg-slate-900 p-8 shadow-sm" data-aos="fade-up" data-aos-delay="100">
                        <div class="w-12 h-12 rounded-full bg-violet-50 dark:bg-violet-950/40 text-violet-600 flex items-center justify-center mb-5">
                            <span class="material-symbols-outlined">map</span>
                        </div>
                        <h3 class="font-bold text-xl text-slate-900 dark:text-white mb-3">Local connection</h3>
                        <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Job openings, vocational training programs, and scholarships are organized in one accessible municipal portal.
                        </p>
                    </article>

                    <article class="rounded-2xl border-t-4 border-indigo-400 bg-white dark:bg-slate-900 p-8 shadow-sm" data-aos="fade-up" data-aos-delay="200">
                        <div class="w-12 h-12 rounded-full bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 flex items-center justify-center mb-5">
                            <span class="material-symbols-outlined">trending_up</span>
                        </div>
                        <h3 class="font-bold text-xl text-slate-900 dark:text-white mb-3">Practical progress</h3>
                        <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Profile information can be compared with opportunity requirements to support matches, applications, and follow-up.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- HIGH-IMPACT CALL TO ACTION BANNER -->
        <section class="w-full py-20 bg-gradient-to-r from-blue-900 via-indigo-900 to-slate-900 text-white relative overflow-hidden">
            <div class="blob-1 absolute -top-12 -left-12 w-64 h-64 rounded-full bg-blue-500/20 blur-2xl pointer-events-none"></div>
            <div class="blob-2 absolute -bottom-12 -right-12 w-80 h-80 rounded-full bg-purple-500/20 blur-2xl pointer-events-none"></div>

            <div class="max-w-5xl mx-auto px-6 text-center relative z-10" data-aos="zoom-in">
                <span class="px-4 py-1.5 rounded-full text-xs font-bold uppercase tracking-widest bg-white/10 border border-white/20 mb-6 inline-block">
                    Panaon Youth Development
                </span>
                <h2 class="font-display font-black text-3xl sm:text-4xl md:text-5xl tracking-tight leading-tight mb-6">
                    Take the First Step in Your Career &amp; Skills Journey
                </h2>
                <p class="text-base sm:text-lg text-blue-100 max-w-2xl mx-auto mb-10 leading-relaxed">
                    Join hundreds of youth registered across Panaon. Build your verified profile, connect with PESO opportunities, and gain official TESDA vocational training.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                    <a href="pages/youth-signup.php"
                        class="w-full sm:w-auto px-8 py-4 rounded-xl font-bold text-primary bg-white hover:bg-slate-100 shadow-xl hover:shadow-2xl transition-all flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-xl">person_add</span>
                        Create Your Free Profile
                    </a>
                    <a href="pages/youth-login.php"
                        class="w-full sm:w-auto px-8 py-4 rounded-xl font-bold text-white bg-white/10 hover:bg-white/20 border border-white/30 backdrop-blur-md transition-all flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-xl">login</span>
                        Sign In to Your Account
                    </a>
                </div>
            </div>
        </section>

    </main>

    <!-- FOOTER -->
    <footer class="w-full bg-slate-950 text-slate-400 pt-16 pb-12 border-t border-slate-800">
        <div class="max-w-7xl mx-auto px-6 lg:px-12">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-10 mb-12">
                <!-- Brand Summary -->
                <div class="space-y-4 md:col-span-2">
                    <div class="flex items-center gap-3">
                        <img src="assets/images/logo.svg" alt="Panaon KK logo" class="w-10 h-10 object-contain" />
                        <span class="text-lg font-headline font-black text-white">Panaon Youth Profiling System</span>
                    </div>
                    <p class="text-xs text-slate-400 leading-relaxed max-w-md">
                        The official Katipunan ng Kabataan profiling and opportunity distribution portal for the Municipality of Panaon, Province of Misamis Occidental. Empowering local youth through legitimate employment and technical upskilling.
                    </p>
                    <p class="text-[11px] text-slate-500">
                        Municipal Hall, Poblacion, Panaon, Misamis Occidental, Philippines 7205
                    </p>
                </div>

                <!-- Navigation Links -->
                <div class="space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-widest text-slate-200">Quick Navigation</h4>
                    <nav class="flex flex-col gap-2 text-xs">
                        <a href="#hero" class="hover:text-blue-400 transition-colors">Home</a>
                        <a href="#how-it-works" class="hover:text-blue-400 transition-colors">How It Works</a>
                        <a href="#matching-system" class="hover:text-blue-400 transition-colors">8-Factor AI Matching</a>
                        <a href="#opportunity-tracks" class="hover:text-blue-400 transition-colors">PESO &amp; TESDA Tracks</a>
                        <a href="#opportunity-tracks" class="hover:text-blue-400 transition-colors">Opportunity Pathways</a>
                        <a href="#faq" class="hover:text-blue-400 transition-colors">FAQ</a>
                        <a href="#about" class="hover:text-blue-400 transition-colors">About Us</a>
                    </nav>
                </div>

                <!-- Youth Portal & Policies -->
                <div class="space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-widest text-slate-200">Youth Portal &amp; Policies</h4>
                    <nav class="flex flex-col gap-2 text-xs">
                        <a href="pages/youth-login.php" class="hover:text-blue-400 transition-colors">Youth Sign In</a>
                        <a href="pages/youth-signup.php" class="hover:text-blue-400 transition-colors">Youth Registration</a>
                        <a href="pages/privacy-policy.php" class="hover:text-blue-400 transition-colors">Privacy Policy</a>
                        <a href="pages/terms-of-service.php" class="hover:text-blue-400 transition-colors">Terms of Service</a>
                    </nav>
                </div>
            </div>

            <div class="pt-8 border-t border-slate-800/80 flex flex-col sm:flex-row justify-between items-center gap-4 text-xs text-slate-500">
                <p>&copy; <?= date('Y'); ?> Municipality of Panaon • Panaon Local Youth Development Office (LYDO). All rights reserved.</p>
                <p class="text-[11px]">Republic Act 10742 Compliant • Protected by Data Privacy Act of 2012</p>
            </div>
        </div>
    </footer>

    <script>
        // Initialize AOS animations safely
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof AOS !== 'undefined') {
                AOS.init({
                    once: true,
                    offset: 80,
                    duration: 700,
                    easing: 'ease-out-cubic'
                });
            }
        });

        // Discrete administrative shortcut (Ctrl+Shift+A) for authorized municipal personnel
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey && e.shiftKey && (e.key === 'A' || e.key === 'a')) {
                e.preventDefault();
                window.location.href = 'pages/login.php';
            }
        });
    </script>

    <!-- INTERACTIVE OPPORTUNITIES MODAL & DETAIL DRAWER -->
    <div x-show="opportunityModalOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        role="dialog"
        aria-modal="true">
        <!-- Backdrop -->
        <div x-show="opportunityModalOpen"
            x-transition:enter="ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="closeOpportunitiesModal()"
            class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity"></div>

        <div class="flex min-h-full items-center justify-center p-3 sm:p-6">
            <div x-show="opportunityModalOpen"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                class="relative w-full max-w-4xl bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden max-h-[90vh] flex flex-col z-10">
                
                <!-- Modal Header -->
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/80 dark:bg-slate-800/60">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center"
                            :class="opportunityFilter === 'jobs' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400' : (opportunityFilter === 'training' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-400' : 'bg-blue-100 text-primary dark:bg-blue-950/60 dark:text-blue-300')">
                            <span class="material-symbols-outlined text-2xl"
                                x-text="opportunityFilter === 'jobs' ? 'work' : (opportunityFilter === 'training' ? 'school' : 'dataset')"></span>
                        </div>
                        <div>
                            <h3 class="text-lg font-black text-slate-900 dark:text-white"
                                x-text="opportunityFilter === 'jobs' ? 'Available PESO Job Openings' : (opportunityFilter === 'training' ? 'Available TESDA Training Programs' : 'All Available Opportunities')"></h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                Verified positions and training programs for Panaon Katipunan ng Kabataan
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="closeOpportunitiesModal()" class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-2xl">close</span>
                    </button>
                </div>

                <!-- Modal Subheader: Filter Pills & Search -->
                <div class="px-6 py-3.5 bg-white dark:bg-slate-900 border-b border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <button type="button"
                            @click="opportunityFilter = 'all'; selectedOpportunity = null"
                            :class="opportunityFilter === 'all' ? 'bg-primary text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer">
                            All (<?= count($openOpportunities) ?>)
                        </button>
                        <button type="button"
                            @click="opportunityFilter = 'jobs'; selectedOpportunity = null"
                            :class="opportunityFilter === 'jobs' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-sm">work</span>
                            <span>PESO Jobs (<?= count($pesoJobs) ?>)</span>
                        </button>
                        <button type="button"
                            @click="opportunityFilter = 'training'; selectedOpportunity = null"
                            :class="opportunityFilter === 'training' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-sm">school</span>
                            <span>TESDA Programs (<?= count($tesdaPrograms) ?>)</span>
                        </button>
                    </div>

                    <div class="relative w-full sm:w-64" x-show="!selectedOpportunity">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-base">search</span>
                        <input type="text"
                            x-model="searchQuery"
                            placeholder="Filter by keyword..."
                            class="w-full pl-9 pr-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-xs placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-primary">
                    </div>
                </div>

                <!-- Modal Body (Scrollable) -->
                <div class="p-6 overflow-y-auto flex-1">
                    
                    <!-- Opportunity Detail View (when an opportunity is selected) -->
                    <template x-if="selectedOpportunity">
                        <div class="space-y-6">
                            <button type="button"
                                @click="selectedOpportunity = null"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-primary hover:underline cursor-pointer">
                                <span class="material-symbols-outlined text-sm">arrow_back</span>
                                <span>Back to opportunities list</span>
                            </button>

                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-4 border-b border-slate-200 dark:border-slate-800">
                                <div>
                                    <div class="flex items-center gap-2 mb-2">
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                                            :class="selectedOpportunity.type === 'Job Opening' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'"
                                            x-text="selectedOpportunity.type === 'Job Opening' ? 'PESO Employment Channel' : 'TESDA Upskilling Channel'"></span>
                                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                            <span>Accepting Applications</span>
                                        </span>
                                    </div>
                                    <h2 class="text-2xl font-black text-slate-900 dark:text-white" x-text="selectedOpportunity.title"></h2>
                                    <p class="text-sm text-slate-600 dark:text-slate-400 mt-1 flex items-center gap-1.5">
                                        <span class="material-symbols-outlined text-sm">business</span>
                                        <span class="font-semibold" x-text="selectedOpportunity.provider_name || selectedOpportunity.training_provider || 'Municipal Government of Panaon'"></span>
                                        <span>•</span>
                                        <span class="material-symbols-outlined text-sm">location_on</span>
                                        <span x-text="selectedOpportunity.location || 'Panaon, Misamis Occidental'"></span>
                                    </p>
                                </div>

                                <div class="text-left sm:text-right">
                                    <template x-if="selectedOpportunity.compensation">
                                        <div class="text-lg font-black text-slate-900 dark:text-white" x-text="selectedOpportunity.compensation"></div>
                                    </template>
                                    <template x-if="!selectedOpportunity.compensation && selectedOpportunity.type !== 'Job Opening'">
                                        <div class="text-sm font-extrabold text-indigo-600 dark:text-indigo-400">100% Tuition-Free</div>
                                    </template>
                                    <div class="text-xs text-slate-500" x-text="selectedOpportunity.total_slots ? selectedOpportunity.total_slots + ' Slots Available' : 'Open Slots'"></div>
                                </div>
                            </div>

                            <!-- Highlights Grid -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div class="bg-slate-50 dark:bg-slate-800/60 p-3 rounded-xl border border-slate-100 dark:border-slate-800">
                                    <p class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Schedule / Modality</p>
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 mt-0.5" x-text="selectedOpportunity.work_schedule || selectedOpportunity.modality || selectedOpportunity.employment_type || 'Standard'"></p>
                                </div>
                                <div class="bg-slate-50 dark:bg-slate-800/60 p-3 rounded-xl border border-slate-100 dark:border-slate-800">
                                    <p class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Duration / Term</p>
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 mt-0.5" x-text="selectedOpportunity.duration || selectedOpportunity.employment_type || 'Regular'"></p>
                                </div>
                                <div class="bg-slate-50 dark:bg-slate-800/60 p-3 rounded-xl border border-slate-100 dark:border-slate-800">
                                    <p class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Certification / Level</p>
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 mt-0.5" x-text="selectedOpportunity.certification || selectedOpportunity.education_level || 'Open Entry'"></p>
                                </div>
                                <div class="bg-slate-50 dark:bg-slate-800/60 p-3 rounded-xl border border-slate-100 dark:border-slate-800">
                                    <p class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Application Deadline</p>
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 mt-0.5" x-text="selectedOpportunity.deadline || 'Ongoing'"></p>
                                </div>
                            </div>

                            <!-- Skills Required -->
                            <div x-show="selectedOpportunity.required_skills && selectedOpportunity.required_skills.length > 0">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Required Competencies &amp; Skills</h4>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="(skill, idx) in selectedOpportunity.required_skills" :key="idx">
                                        <span class="px-3 py-1 bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300 rounded-lg text-xs font-semibold border border-blue-200/60 dark:border-blue-900/40" x-text="skill"></span>
                                    </template>
                                </div>
                            </div>

                            <!-- Description -->
                            <div x-show="selectedOpportunity.description">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Program / Job Description</h4>
                                <div class="bg-slate-50 dark:bg-slate-800/40 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 text-xs sm:text-sm text-slate-700 dark:text-slate-300 leading-relaxed whitespace-pre-line" x-text="selectedOpportunity.description"></div>
                            </div>

                            <!-- Benefits -->
                            <div x-show="selectedOpportunity.benefits">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Benefits &amp; Package</h4>
                                <p class="text-xs sm:text-sm text-slate-700 dark:text-slate-300 leading-relaxed" x-text="selectedOpportunity.benefits"></p>
                            </div>

                            <!-- Actions -->
                            <div class="pt-4 border-t border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-4">
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    Applications are processed under Republic Act 10742 by designated municipal coordinators.
                                </p>
                                <div class="flex items-center gap-3 w-full sm:w-auto">
                                    <template x-if="window.IS_YOUTH_LOGGED_IN">
                                        <a href="pages/opportunities.php"
                                            class="w-full sm:w-auto px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-center text-xs sm:text-sm shadow-md transition-all flex items-center justify-center gap-2">
                                            <span class="material-symbols-outlined text-base">send</span>
                                            <span>Apply via Youth Portal</span>
                                        </a>
                                    </template>
                                    <template x-if="!window.IS_YOUTH_LOGGED_IN">
                                        <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                                            <a href="pages/youth-login.php"
                                                class="px-5 py-2.5 bg-primary hover:bg-primary-container text-white font-bold rounded-xl text-center text-xs transition-all shadow flex items-center justify-center gap-1.5">
                                                <span class="material-symbols-outlined text-sm">login</span>
                                                <span>Sign In to Apply</span>
                                            </a>
                                            <a href="pages/youth-signup.php"
                                                class="px-5 py-2.5 border border-primary/30 text-primary hover:bg-primary/5 font-bold rounded-xl text-center text-xs transition-all flex items-center justify-center gap-1.5">
                                                <span class="material-symbols-outlined text-sm">how_to_reg</span>
                                                <span>Create Free Youth Profile</span>
                                            </a>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Opportunity List View (Cards Grid inside Modal) -->
                    <template x-if="!selectedOpportunity">
                        <div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <template x-for="opp in filteredOpportunities" :key="opp.id">
                                    <div class="p-5 rounded-2xl border border-slate-200 dark:border-slate-800 hover:border-primary/50 dark:hover:border-primary/50 bg-white dark:bg-slate-800/80 shadow-sm hover:shadow transition-all flex flex-col justify-between">
                                        <div>
                                            <div class="flex items-center justify-between gap-2 mb-2">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                    :class="opp.type === 'Job Opening' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'"
                                                    x-text="opp.type === 'Job Opening' ? 'PESO Job' : 'TESDA Training'"></span>
                                                <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                                    <span>Open</span>
                                                </span>
                                            </div>

                                            <h4 class="text-base font-bold text-slate-900 dark:text-white line-clamp-1" x-text="opp.title"></h4>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 font-medium mb-3 truncate" x-text="opp.provider_name || opp.training_provider || 'Municipal Government of Panaon'"></p>

                                            <div class="space-y-1 text-xs text-slate-600 dark:text-slate-300 mb-4">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="material-symbols-outlined text-xs text-slate-400">location_on</span>
                                                    <span class="truncate" x-text="opp.location || 'Panaon, Misamis Occidental'"></span>
                                                </div>
                                                <div class="flex items-center gap-1.5" x-show="opp.compensation">
                                                    <span class="material-symbols-outlined text-xs text-slate-400">payments</span>
                                                    <span class="font-semibold text-slate-800 dark:text-slate-200" x-text="opp.compensation"></span>
                                                </div>
                                                <div class="flex items-center gap-1.5" x-show="!opp.compensation && opp.type !== 'Job Opening'">
                                                    <span class="material-symbols-outlined text-xs text-slate-400">school</span>
                                                    <span class="font-semibold text-indigo-600 dark:text-indigo-400">100% Free Tuition / TESDA</span>
                                                </div>
                                                <div class="flex items-center gap-1.5" x-show="opp.total_slots">
                                                    <span class="material-symbols-outlined text-xs text-slate-400">group</span>
                                                    <span x-text="opp.total_slots + ' Slots Available'"></span>
                                                </div>
                                            </div>
                                        </div>

                                        <button type="button"
                                            @click="viewOpportunity(opp)"
                                            class="w-full py-2 bg-slate-100 hover:bg-primary text-slate-700 hover:text-white rounded-xl font-bold text-xs transition-colors flex items-center justify-center gap-1.5 cursor-pointer">
                                            <span>View Full Details &amp; Apply</span>
                                            <span class="material-symbols-outlined text-sm">arrow_forward</span>
                                        </button>
                                    </div>
                                </template>
                            </div>

                            <!-- Empty Search inside modal -->
                            <div x-show="filteredOpportunities.length === 0" class="text-center py-12">
                                <span class="material-symbols-outlined text-4xl text-slate-400 mb-2">search_off</span>
                                <h4 class="text-base font-bold text-slate-800 dark:text-slate-200">No opportunities match this filter</h4>
                                <p class="text-xs text-slate-500 mt-1 mb-4">Try clearing your search query or switching tabs.</p>
                                <button type="button" @click="searchQuery = ''; opportunityFilter = 'all'" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 text-xs font-bold rounded-xl text-slate-700 dark:text-slate-300 cursor-pointer">
                                    Show All Opportunities
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
    <script src="<?php echo htmlspecialchars($basePath ?? '', ENT_QUOTES, 'UTF-8'); ?>/assets/js/instant-prefetch.js" defer></script>
</body>

</html>
