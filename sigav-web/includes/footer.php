
        </div><!-- .page-content -->
    </div><!-- .main-content -->
</div><!-- .app-layout -->

<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
        document.getElementById('sidebarOverlay').classList.toggle('show');
    }

    function toggleTheme() {
        var html = document.documentElement;
        var current = html.getAttribute('data-theme');
        var next = current === 'dark' ? 'light' : 'dark';
        html.setAttribute('data-theme', next);
        localStorage.setItem('sigav-theme', next);
        updateThemeIcon(next);
    }

    function updateThemeIcon(theme) {
        var icon = document.getElementById('themeIcon');
        if (!icon) return;
        icon.innerHTML = theme === 'dark'
            ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>'
            : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>';
    }

    // Auto-ocultar notificaciones temporales (.msg-success y .auto-dismiss) a los 4 segundos
    function scheduleAutoDismissAlerts(root) {
        (root || document).querySelectorAll('.msg-success, .auto-dismiss').forEach(function(el) {
            if (el.dataset.autoDismissBound) return;
            el.dataset.autoDismissBound = '1';
            el.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
            setTimeout(function() {
                el.style.opacity = '0';
                el.style.transform = 'translateY(-4px)';
                setTimeout(function() {
                    if (el.parentNode) el.style.display = 'none';
                }, 400);
            }, 4000);
        });
    }

    // Inicializar ícono correcto al cargar y programar auto-ocultado de alertas
    updateThemeIcon(document.documentElement.getAttribute('data-theme') || 'light');
    scheduleAutoDismissAlerts(document);
</script>
</body>
</html>
