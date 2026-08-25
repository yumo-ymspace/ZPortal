<?php
// Ensure an active tab is defined, default to dashboard
$active_tab = isset($active_tab) ? $active_tab : basename($_SERVER['PHP_SELF'], ".php");

// Check if we are in onboarding mode (either explicitly passed or detected from URL)
$is_onboarding = isset($is_onboarding) ? $is_onboarding : ($active_tab === 'onboarding' || strpos($_SERVER['REQUEST_URI'], 'onboarding') !== false);
?>

<style>
    /* --- GLOBAL DARK MODE OVERRIDES (GREEN-TINTED DEEP DARKS) --- */
    html.dark {
        --bg: #020c07 !important;
        --white: #071410 !important;
        --surface: #0a1f18 !important;
        --text: #ecfdf5 !important;
        --text-light: #6ee7b7 !important;
        --card-border: #134e4a !important;
        --empty-bg: #020c07 !important;
        --hover-bg: #0a1f18 !important;
        --modal-overlay: rgba(0,0,0,0.85) !important;
        --holiday-bg: #450a0a !important;
        --break-bg: #172554 !important;
        --primary-light: rgba(5,150,105,0.15) !important;
        --shadow: 0 10px 25px -5px rgba(0,0,0,0.9), 0 8px 10px -6px rgba(0,0,0,0.7) !important;
    }

    /* --- SIDEBAR BASE LAYOUT --- */
    .sidebar {
        width: 272px;
        background: rgba(255,255,255,0.92);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-right: 1px solid rgba(5,150,105,0.12);
        display: flex;
        flex-direction: column;
        flex-shrink: 0;
        z-index: 50;
        transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1), background-color 0.3s, border-color 0.3s;
        box-shadow: 4px 0 24px rgba(5,150,105,0.07);
    }

    html.dark .sidebar {
        background: rgba(7,20,16,0.96);
        border-color: rgba(6,95,70,0.4);
        box-shadow: 4px 0 24px rgba(0,0,0,0.4);
    }

    .sidebar-header {
        padding: 1.5rem 1.5rem 1.25rem;
        background: linear-gradient(135deg, #059669 0%, #047857 100%);
        position: relative;
        overflow: hidden;
        flex-shrink: 0;
    }
    .sidebar-header::after {
        content: '';
        position: absolute;
        top: -30px; right: -30px;
        width: 100px; height: 100px;
        background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
        border-radius: 50%;
        pointer-events: none;
    }
    
    .sidebar-menu { 
        flex-grow: 1; 
        padding: 0 1.25rem; 
        overflow-y: auto; 
        overflow-x: hidden; 
    }

    /* Custom thin, refined scrollbar */
    .sidebar-menu::-webkit-scrollbar { width: 4px; }
    .sidebar-menu::-webkit-scrollbar-track { background: transparent; }
    .sidebar-menu::-webkit-scrollbar-thumb { background: var(--card-border); border-radius: 10px; }
    .sidebar-menu::-webkit-scrollbar-thumb:hover { background: var(--text-light); }

    /* --- MENU TYPOGRAPHY & LINKS --- */
    .menu-section { 
        font-size: 0.7rem; 
        font-weight: 800; 
        color: var(--text-light); 
        text-transform: uppercase; 
        margin: 1.75rem 0 0.5rem 0.5rem; 
        letter-spacing: 1.5px; 
        opacity: 0.8;
    }
    
    .menu-item { 
        display: flex; 
        align-items: center; 
        gap: 0.85rem; 
        padding: 0.85rem 1.15rem; 
        color: var(--text); 
        text-decoration: none; 
        border-radius: 0.75rem; 
        font-weight: 600; 
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
        margin-bottom: 0.35rem; 
        font-size: 0.95rem; 
        border: 1px solid transparent; 
        background: transparent; 
        cursor: pointer; 
        width: 100%; 
        box-sizing: border-box; 
        text-align: left; 
        font-family: inherit; 
    }

    /* Hover Micro-interaction */
    .menu-item:hover:not(.active):not(.ai-btn) {
        background: var(--primary-light);
        color: var(--primary);
        border-color: rgba(5,150,105,0.15);
        transform: translateX(4px);
    }
    
    /* Premium Active State */
    .menu-item.active:not(.ai-btn) { 
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%); 
        color: white; 
        box-shadow: 0 4px 15px rgba(0, 106, 78, 0.25);
        border-color: rgba(0,0,0,0.05);
        font-weight: 700;
    }
    
    .menu-item.active i { opacity: 1; text-shadow: 0 2px 4px rgba(0,0,0,0.2); }
    .menu-item i { width: 22px; text-align: center; font-size: 1.15rem; opacity: 0.7; transition: all 0.3s ease; }
    .menu-item:hover:not(.active) i { opacity: 1; transform: scale(1.1); }

    /* --- PREMIUM AI BUTTON --- */
    @keyframes gradientShift {
        0% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }
    .ai-btn {
        background: linear-gradient(270deg, var(--primary), var(--accent), var(--primary-dark));
        background-size: 200% 200%;
        animation: gradientShift 6s ease infinite;
        color: white !important;
        margin-top: 10px;
        font-weight: 800;
        box-shadow: 0 4px 15px rgba(0, 106, 78, 0.3);
        border: 1px solid rgba(255,255,255,0.1);
        position: relative;
        overflow: hidden;
    }
    .ai-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 106, 78, 0.4);
    }
    .ai-badge {
        background: rgba(0,0,0,0.3); 
        font-size: 0.65rem; 
        padding: 3px 8px; 
        border-radius: 6px; 
        margin-left: auto; 
        letter-spacing: 0.5px;
        backdrop-filter: blur(4px);
        border: 1px solid rgba(255,255,255,0.1);
    }
    
    /* --- SIDEBAR FOOTER & PROFILE --- */
    .sidebar-footer { 
        padding: 1.5rem 1.25rem; 
        border-top: 1px solid var(--card-border); 
        background: var(--empty-bg); 
        transition: background-color 0.3s; 
    }
    
    .profile-ring {
        background: linear-gradient(135deg, var(--primary), var(--accent));
        border-radius: 50%;
        padding: 2.5px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    }
    
    .profile-ring img {
        border: 2px solid var(--empty-bg);
    }
    
    .logout-btn { 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        gap: 0.6rem; 
        color: #ef4444; 
        text-decoration: none; 
        font-size: 0.9rem; 
        font-weight: 700; 
        padding: 0.85rem; 
        border-radius: 0.75rem; 
        background: rgba(239, 68, 68, 0.05); 
        transition: all 0.3s ease; 
        width: 100%; 
        box-sizing: border-box; 
    }
    .logout-btn:hover { 
        background: #ef4444; 
        color: white; 
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.25); 
        transform: translateY(-1px);
    }

    /* --- GLASSMORPHIC MOBILE TOPBAR --- */
    .mobile-topbar { 
        display: none; 
        background: rgba(255, 255, 255, 0.85); 
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        padding: 1rem 1.5rem; 
        border-bottom: 1px solid var(--card-border); 
        justify-content: space-between; 
        align-items: center; 
        position: sticky; 
        top: 0; 
        z-index: 40; 
        box-shadow: 0 4px 20px rgba(0,0,0,0.03); 
        transition: background-color 0.3s, border-color 0.3s; 
    }
    html.dark .mobile-topbar { background: rgba(7, 20, 16, 0.9); }
    
    .sidebar-overlay { 
        display: none; position: fixed; inset: 0; 
        background: var(--modal-overlay); z-index: 45; 
        backdrop-filter: blur(3px); 
        transition: opacity 0.3s ease;
    }

    /* Logo specifics */
    .brand-logo {
        width: 42px; height: 42px; object-fit: contain;
        border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.25);
        background-color: #ffffff; padding: 3px; box-sizing: border-box;
        transition: transform 0.3s ease; flex-shrink: 0;
    }
    .sidebar-header:hover .brand-logo { transform: scale(1.05) rotate(-2deg); }
    .brand-title {
        font-weight: 900; font-size: 1.55rem; color: white;
        letter-spacing: -0.75px; line-height: 1;
        text-shadow: 0 1px 3px rgba(0,0,0,0.2);
    }
    .brand-subtitle {
        font-size: 0.68rem; color: rgba(255,255,255,0.7);
        font-weight: 500; margin-top: 2px; letter-spacing: 0.2px;
    }

    .mobile-brand-logo {
        width: 36px; height: 36px; object-fit: contain; 
        border-radius: 8px; background-color: #ffffff; padding: 2px;
        box-sizing: border-box; box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    }

    @media (max-width: 900px) {
        .app-container { flex-direction: column; }
        .sidebar { position: fixed; top: 0; bottom: 0; left: 0; height: 100%; transform: translateX(-100%); box-shadow: none; }
        .sidebar.open { transform: translateX(0); box-shadow: 10px 0 25px rgba(0,0,0,0.15); }
        .mobile-topbar { display: flex; }
        .sidebar-overlay.active { display: block; opacity: 1; }
    }

    /* --- BUTTERY SMOOTH CSS TOGGLE SWITCH --- */
    .theme-toggle-wrapper { padding: 1.5rem 1.25rem; margin-top: auto; box-sizing: border-box; width: 100%; }
    
    .theme-switch {
        position: relative; width: 100%; height: 48px; border-radius: 24px;
        background: var(--empty-bg); border: 1px solid var(--card-border);
        display: flex; align-items: center; cursor: pointer; box-sizing: border-box;
        transition: background 0.4s ease, border-color 0.4s ease; overflow: hidden;
        box-shadow: inset 0 2px 4px rgba(0,0,0,0.05);
        -webkit-tap-highlight-color: transparent;
    }
    
    html.dark .theme-switch { background: rgba(255, 255, 255, 0.05); }

    .theme-switch-track {
        position: absolute; inset: 0; display: flex; align-items: center; z-index: 2; pointer-events: none;
    }
    
    .theme-switch-icon {
        flex: 1; text-align: center; font-size: 0.85rem; font-weight: 800; color: var(--text-light);
        display: flex; align-items: center; justify-content: center; gap: 6px; transition: color 0.4s ease;
    }
    
    .theme-switch-thumb {
        position: absolute; top: 4px; bottom: 4px; left: 4px;
        width: calc(50% - 4px); /* Fills exactly half minus padding */
        background: var(--white); border-radius: 20px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.05);
        transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), background 0.4s ease;
        z-index: 1;
    }
    
    /* Hardware accelerated, buttery smooth transform instead of 'left' animating */
    html.dark .theme-switch-thumb {
        transform: translateX(100%);
        background: #0a1f18;
    }
    
    /* Dynamic Icon Coloring */
    html:not(.dark) .icon-light { color: var(--primary); }
    html.dark .icon-dark { color: var(--text); }

</style>

<!-- Mobile Topbar -->
<div class="mobile-topbar">
    <div style="display: flex; align-items: center; gap: 0.85rem;">
        <img src="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" alt="Logo" class="mobile-brand-logo">
        <span style="font-weight: 900; font-size: 1.3rem; color: var(--primary); letter-spacing: -0.5px;">ZPortal</span>
    </div>
    
    <?php if (!$is_onboarding): ?>
    <button onclick="window.toggleSidebar()" style="background: none; border: none; font-size: 1.5rem; color: var(--text); cursor: pointer; padding: 5px; border-radius: 8px; transition: background 0.2s;">
        <i class="fas fa-bars"></i>
    </button>
    <?php endif; ?>
</div>

<!-- Sidebar Overlay for mobile -->
<?php if (!$is_onboarding): ?>
<div id="sidebarOverlay" class="sidebar-overlay" onclick="window.toggleSidebar()"></div>
<?php endif; ?>

<!-- Left Sidebar -->
<aside id="sidebar" class="sidebar">
    <div class="sidebar-header">
        <a href="/index" style="display: flex; align-items: center; gap: 0.875rem; text-decoration: none; position: relative; z-index: 1;">
            <img src="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" alt="Logo" class="brand-logo">
            <div>
                <div class="brand-title">ZPortal</div>
                <div class="brand-subtitle">Zhonghua Sec School</div>
            </div>
        </a>
    </div>

    <!-- Added specific ID for Scroll Position Memory -->
    <div class="sidebar-menu" id="sidebarScrollArea">
        <?php if ($is_onboarding): ?>
            <!-- ONBOARDING SPECIFIC NAVIGATION (Prevent Soft Locks) -->
            <div style="padding: 2rem 1rem; text-align: center; color: var(--text-light); font-size: 0.95rem; line-height: 1.6; margin-top: 1rem;">
                <i class="fas fa-info-circle" style="font-size: 2.5rem; color: var(--primary); margin-bottom: 1rem; display: block; opacity: 0.8;"></i>
                <strong>Action Required</strong><br>
                Please complete your profile setup to access all ZPortal features.
            </div>
            
            <a href="/logout" class="logout-btn" style="margin-top: 1rem;">
                <i class="fas fa-sign-out-alt"></i> Logout & Switch Account
            </a>
            
        <?php else: ?>
            <!-- STANDARD NAVIGATION -->
            <div class="menu-section">Main</div>
            <a href="/index" class="menu-item <?php echo $active_tab == 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-border-all"></i> Dashboard
            </a>
            <a href="/calendar" class="menu-item <?php echo $active_tab == 'calendar' ? 'active' : ''; ?>">
                <i class="far fa-calendar-alt"></i> Calendar
            </a>
            <a href="/grp_class" class="menu-item <?php echo $active_tab == 'groups' ? 'active' : ''; ?>">
                <i class="fas fa-layer-group"></i> Groups & Classes
            </a>
            
            <div class="menu-section">Notes</div>
            <a href="/notes" class="menu-item <?php echo $active_tab == 'notes' ? 'active' : ''; ?>">
                <i class="fas fa-book"></i> My Notes
            </a>
            <a href="/comm_notes" class="menu-item <?php echo $active_tab == 'community' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i> Community Notes
            </a>
            
            <div class="menu-section">Study</div>
            <a href="/study_tool" class="menu-item <?php echo $active_tab == 'study_tools' ? 'active' : ''; ?>">
                <i class="fas fa-brain"></i> Study Tools
            </a>
            <a href="/news" class="menu-item <?php echo $active_tab == 'news' ? 'active' : ''; ?>">
                <i class="fas fa-globe-americas"></i> Global News
            </a>
            
            <div class="menu-section">Intelligence</div>
            <a href="/zhssai" class="menu-item ai-btn <?php echo $active_tab == 'zhssai' ? 'active' : ''; ?>">
                <i class="fas fa-robot"></i> ZHSS AI 
                <span class="ai-badge">ALPHA</span>
            </a>

            <div class="menu-section">Help & Support</div>
            <a href="/feedback" class="menu-item <?php echo $active_tab == 'feedback' ? 'active' : ''; ?>">
                <i class="fas fa-comment-dots"></i> Feedback
            </a>
            <a href="/credits" class="menu-item <?php echo $active_tab == 'credits' ? 'active' : ''; ?>">
                <i class="fas fa-code-branch"></i> Credits
            </a>

            <div class="menu-section">Account</div>
            <a href="/account_settings" class="menu-item <?php echo $active_tab == 'account_settings' ? 'active' : ''; ?>">
                <i class="fas fa-user-cog"></i> Account Settings
            </a>
        <?php endif; ?>
    </div>

    <!-- Ultra-Smooth CSS Powered Theme Toggle -->
    <div class="theme-toggle-wrapper">
        <div class="theme-switch" onclick="window.toggleTheme()" title="Toggle Theme">
            <div class="theme-switch-thumb"></div>
            <div class="theme-switch-track">
                <div class="theme-switch-icon icon-light"><i class="fas fa-sun"></i> Light</div>
                <div class="theme-switch-icon icon-dark"><i class="fas fa-moon"></i> Dark</div>
            </div>
        </div>
    </div>

    <?php if (!$is_onboarding): ?>
    <div class="sidebar-footer">
        <div style="display: flex; align-items: center; gap: 0.85rem; margin-bottom: 1.25rem;">
            <div class="profile-ring">
                <?php
                $_sidebar_avatar = !empty($user['avatar_url'])
                    ? $user['avatar_url']
                    : '/assets/avatars/default_' . ((intval($user['id'] ?? 1) % 6) + 1) . '.svg';
                ?>
                <img src="<?php echo htmlspecialchars($_sidebar_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="Avatar" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; display: block; background: var(--card-border);">
            </div>
            <div style="flex-grow: 1; overflow: hidden;">
                <div style="font-weight: 800; font-size: 0.95rem; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; letter-spacing: -0.2px;">
                    <?php echo htmlspecialchars($user['name'] ?? 'User'); ?>
                </div>
                <div style="font-size: 0.75rem; color: var(--text-light); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: 500; margin-top: 2px;">
                    <?php echo htmlspecialchars($user['class_name'] ?? ''); ?> • 
                    <?php echo isset($user['is_admin']) && $user['is_admin'] == 1 ? '<span style="color:var(--accent); font-weight: 800;">Admin</span>' : 'Student'; ?>
                </div>
            </div>
        </div>
        <a href="/logout" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i> Sign Out
        </a>
    </div>
    <?php endif; ?>
</aside>

<script>
    if (typeof window.toggleTheme !== 'function') {
        window.toggleTheme = function() {
            document.documentElement.classList.toggle('dark');
            const isDark = document.documentElement.classList.contains('dark');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
        };

        window.toggleSidebar = function() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            if(sidebar) sidebar.classList.toggle('open');
            if(overlay) overlay.classList.toggle('active');
        };
    }

    // SCROLL POSITION RETENTION LOGIC
    document.addEventListener('DOMContentLoaded', () => {
        const scrollArea = document.getElementById('sidebarScrollArea');
        if (scrollArea) {
            // Instantly restore saved scroll position from sessionStorage
            const savedScrollPos = sessionStorage.getItem('zportal_sidebar_scroll');
            if (savedScrollPos !== null) {
                scrollArea.scrollTop = parseInt(savedScrollPos, 10);
            }
            
            // Save scroll position whenever the user scrolls
            scrollArea.addEventListener('scroll', () => {
                sessionStorage.setItem('zportal_sidebar_scroll', scrollArea.scrollTop);
            }, { passive: true }); // passive: true optimizes scrolling performance
        }
    });
</script>