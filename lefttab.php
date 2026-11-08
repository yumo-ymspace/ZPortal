<?php
$active_tab = isset($active_tab) ? $active_tab : basename($_SERVER['PHP_SELF'], '.php');
$is_onboarding = isset($is_onboarding)
    ? $is_onboarding
    : ($active_tab === 'onboarding' || strpos($_SERVER['REQUEST_URI'], 'onboarding') !== false);
?>

<div class="mobile-topbar">
    <a class="mobile-topbar-brand" href="/index" aria-label="ZPortal dashboard">
        <img src="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" alt="Zhonghua Secondary School logo" class="mobile-brand-logo">
        <span class="mobile-brand-copy">
            <span class="mobile-brand-title">ZPortal</span>
            <span class="mobile-brand-subtitle">Student workspace</span>
        </span>
    </a>

    <?php if (!$is_onboarding): ?>
        <button class="mobile-menu-toggle" type="button" onclick="window.toggleSidebar()" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">
            <i class="fas fa-bars" aria-hidden="true"></i>
        </button>
    <?php endif; ?>
</div>

<?php if (!$is_onboarding): ?>
    <div id="sidebarOverlay" class="sidebar-overlay" onclick="window.toggleSidebar()" aria-hidden="true"></div>
<?php endif; ?>

<aside id="sidebar" class="sidebar" aria-label="Primary navigation">
    <div class="sidebar-header">
        <a class="brand-link" href="/index" aria-label="ZPortal dashboard">
            <img src="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" alt="Zhonghua Secondary School logo" class="brand-logo">
            <span class="brand-copy">
                <span class="brand-title">ZPortal</span>
                <span class="brand-subtitle">Student workspace</span>
            </span>
        </a>
    </div>

    <nav class="sidebar-menu" id="sidebarScrollArea">
        <?php if ($is_onboarding): ?>
            <div class="onboarding-callout">
                <i class="fas fa-info-circle" aria-hidden="true"></i>
                <strong>Finish your setup</strong>
                Choose your class and CCA so ZPortal can personalize your workspace.
            </div>
            <a href="/logout" class="logout-btn">
                <i class="fas fa-sign-out-alt" aria-hidden="true"></i>
                Switch account
            </a>
        <?php else: ?>
            <div class="menu-section">Workspace</div>
            <a href="/index" class="menu-item <?php echo $active_tab === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-border-all" aria-hidden="true"></i><span>Dashboard</span>
            </a>
            <a href="/calendar" class="menu-item <?php echo $active_tab === 'calendar' ? 'active' : ''; ?>">
                <i class="far fa-calendar" aria-hidden="true"></i><span>Calendar</span>
            </a>
            <a href="/grp_class" class="menu-item <?php echo $active_tab === 'groups' ? 'active' : ''; ?>">
                <i class="fas fa-layer-group" aria-hidden="true"></i><span>Groups &amp; Classes</span>
            </a>

            <div class="menu-section">Study</div>
            <a href="/notes" class="menu-item <?php echo $active_tab === 'notes' ? 'active' : ''; ?>">
                <i class="fas fa-book-open" aria-hidden="true"></i><span>My Notes</span>
            </a>
            <a href="/comm_notes" class="menu-item <?php echo $active_tab === 'community' ? 'active' : ''; ?>">
                <i class="fas fa-users" aria-hidden="true"></i><span>Community Notes</span>
            </a>
            <a href="/study_tool" class="menu-item <?php echo $active_tab === 'study_tools' ? 'active' : ''; ?>">
                <i class="fas fa-brain" aria-hidden="true"></i><span>Study Tools</span>
            </a>
            <a href="/news" class="menu-item <?php echo $active_tab === 'news' ? 'active' : ''; ?>">
                <i class="fas fa-newspaper" aria-hidden="true"></i><span>Global News</span>
            </a>

            <div class="menu-section">Intelligence</div>
            <a href="/zhssai" class="menu-item ai-btn <?php echo $active_tab === 'zhssai' ? 'active' : ''; ?>">
                <i class="fas fa-robot" aria-hidden="true"></i><span>ZHSS AI</span><span class="ai-badge">ALPHA</span>
            </a>

            <div class="menu-section">Support</div>
            <a href="/feedback" class="menu-item <?php echo $active_tab === 'feedback' ? 'active' : ''; ?>">
                <i class="fas fa-comment-dots" aria-hidden="true"></i><span>Feedback</span>
            </a>
            <a href="/credits" class="menu-item <?php echo $active_tab === 'credits' ? 'active' : ''; ?>">
                <i class="fas fa-code-branch" aria-hidden="true"></i><span>Credits</span>
            </a>
            <a href="/account_settings" class="menu-item <?php echo $active_tab === 'account_settings' ? 'active' : ''; ?>">
                <i class="fas fa-user-cog" aria-hidden="true"></i><span>Account Settings</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="theme-toggle-wrapper">
        <button class="theme-switch" type="button" onclick="window.toggleTheme()" aria-label="Toggle light and dark mode">
            <span class="theme-switch-thumb" aria-hidden="true"></span>
            <span class="theme-switch-track" aria-hidden="true">
                <span class="theme-switch-icon icon-light"><i class="fas fa-sun"></i> Light</span>
                <span class="theme-switch-icon icon-dark"><i class="fas fa-moon"></i> Dark</span>
            </span>
        </button>
    </div>

    <?php if (!$is_onboarding): ?>
        <div class="sidebar-footer">
            <div class="profile-row">
                <div class="profile-ring">
                    <?php
                    $_sidebar_avatar = !empty($user['avatar_url'])
                        ? $user['avatar_url']
                        : '/assets/avatars/default_' . ((intval($user['id'] ?? 1) % 6) + 1) . '.svg';
                    ?>
                    <img src="<?php echo htmlspecialchars($_sidebar_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="Your profile avatar">
                </div>
                <div class="profile-copy">
                    <div class="profile-name"><?php echo htmlspecialchars($user['name'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="profile-meta">
                        <?php echo htmlspecialchars($user['class_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?> ·
                        <?php echo isset($user['is_admin']) && $user['is_admin'] == 1 ? 'Admin' : 'Student'; ?>
                    </div>
                </div>
            </div>
            <a href="/logout" class="logout-btn">
                <i class="fas fa-sign-out-alt" aria-hidden="true"></i> Sign out
            </a>
        </div>
    <?php endif; ?>
</aside>

<script>
    window.toggleTheme = window.toggleTheme || function () {
        document.documentElement.classList.toggle('dark');
        localStorage.setItem('theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light');
    };

    window.toggleSidebar = window.toggleSidebar || function () {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggle = document.querySelector('.mobile-menu-toggle');
        const isOpen = sidebar && sidebar.classList.toggle('open');
        if (overlay) overlay.classList.toggle('active', isOpen);
        if (toggle) toggle.setAttribute('aria-expanded', String(Boolean(isOpen)));
    };

    document.addEventListener('DOMContentLoaded', function () {
        const scrollArea = document.getElementById('sidebarScrollArea');
        if (scrollArea) {
            const savedScrollPosition = sessionStorage.getItem('zportal_sidebar_scroll');
            if (savedScrollPosition !== null) scrollArea.scrollTop = parseInt(savedScrollPosition, 10);
            scrollArea.addEventListener('scroll', function () {
                sessionStorage.setItem('zportal_sidebar_scroll', String(scrollArea.scrollTop));
            }, { passive: true });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && document.getElementById('sidebar')?.classList.contains('open')) {
                window.toggleSidebar();
            }
        });
    });
</script>
