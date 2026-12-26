    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle Theme
        function toggleTheme() {
            const html = document.documentElement;
            const currentTheme = html.getAttribute('data-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            html.setAttribute('data-theme', newTheme);
            document.cookie = `theme=${newTheme}; path=/; max-age=${60*60*24*365}`;
            updateThemeIcon(newTheme);
        }

        function updateThemeIcon(theme) {
            const icon = document.getElementById('themeIcon');
            if (icon) {
                if (theme === 'dark') {
                    icon.classList.remove('bi-sun-fill');
                    icon.classList.add('bi-moon-stars-fill');
                } else {
                    icon.classList.remove('bi-moon-stars-fill');
                    icon.classList.add('bi-sun-fill');
                }
            }
        }

        // Inicializar tema
        document.addEventListener('DOMContentLoaded', function() {
            const savedTheme = document.documentElement.getAttribute('data-theme') || 'dark';
            updateThemeIcon(savedTheme);

            // Mostrar modal de alertas en dashboard
            <?php if($paginaActual === 'index' && $alertasStockModal > 0): ?>
            const stockModal = new bootstrap.Modal(document.getElementById('stockAlertModal'));
            stockModal.show();
            
            // Cargar alertas detalladas
            fetch('api/get_stock_alerts.php')
                .then(r => r.text())
                .then(html => {
                    document.getElementById('stockAlertContent').innerHTML = html;
                });
            <?php endif; ?>
        });

        // Toggle sidebar en móvil
        document.querySelector('.menu-toggle')?.addEventListener('click', () => {
            document.getElementById('sidebar').classList.toggle('active');
        });

        // Cerrar sidebar al hacer clic fuera en móvil
        document.addEventListener('click', (e) => {
            if (window.innerWidth < 992) {
                const sidebar = document.getElementById('sidebar');
                const toggle = document.querySelector('.menu-toggle');
                if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
    </script>
</body>
</html>