/* Shared behaviour: mobile sidebar, confirms, auto-submit, password toggle, print. */
(function () {
    'use strict';

    function byId(id) {
        return document.getElementById(id);
    }

    // ---------- Mobile sidebar ----------
    var sidebar = byId('sidebar');
    var overlay = byId('sbOverlay');
    var toggle = byId('sbToggle');

    function setMenu(open) {
        if (!sidebar) return;
        sidebar.classList.toggle('open', open);
        if (overlay) overlay.classList.toggle('show', open);
        document.body.classList.toggle('menu-open', open);
        if (toggle) toggle.setAttribute('aria-expanded', String(open));
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            setMenu(!sidebar.classList.contains('open'));
        });
    }
    if (overlay) {
        overlay.addEventListener('click', function () { setMenu(false); });
    }
    if (sidebar) {
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () { setMenu(false); });
        });
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setMenu(false);
    });

    // Theme toggling lives inline in includes/sidebar.php so it works without cached JS.

    // ---------- Horizontally scrollable tables ----------
    document.querySelectorAll('main table').forEach(function (table) {
        if (table.parentElement.classList.contains('table-scroll')) return;
        var wrap = document.createElement('div');
        wrap.className = 'table-scroll';
        table.parentNode.insertBefore(wrap, table);
        wrap.appendChild(table);
    });

    // ---------- Confirmation prompts ----------
    document.addEventListener('submit', function (event) {
        var message = event.target.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });
    document.addEventListener('click', function (event) {
        var button = event.target.closest('button[data-confirm]');
        if (button && !window.confirm(button.getAttribute('data-confirm'))) {
            event.preventDefault();
        }
    });

    // ---------- Select/date auto-submit ----------
    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-autosubmit]') && event.target.form) {
            event.target.form.submit();
        }
    });

    // Request Access shows only the affiliation field for the selected role.
    var roleSelect = byId('role');
    if (roleSelect) {
        var rolePanels = document.querySelectorAll('[data-role-panel]');
        function syncRolePanel() {
            rolePanels.forEach(function (panel) {
                var visible = roleSelect.value !== '' &&
                    ((roleSelect.value === 'Dean') === (panel.dataset.rolePanel === 'school'));
                panel.hidden = !visible;
                panel.querySelector('select').disabled = !visible;
            });
        }
        roleSelect.addEventListener('change', syncRolePanel);
        syncRolePanel();
    }

    // ---------- Print ----------
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-print]')) window.print();
    });

    // ---------- Show / hide password ----------
    function togglePassword(button) {
        var input = byId(button.getAttribute('data-toggle-password'));
        if (!input) return;
        var showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-toggle-password]');
        if (button) togglePassword(button);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        var button = event.target.closest('[data-toggle-password]');
        if (button) {
            event.preventDefault();
            togglePassword(button);
        }
    });
})();
