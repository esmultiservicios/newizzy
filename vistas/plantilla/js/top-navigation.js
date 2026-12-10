
(() => {
    const bar = document.querySelector('.izzy-topbar');
    if (!bar) return;

    const inline = bar.querySelector('[data-quick-inline]');
    const strip = inline.parentElement;
    const more = document.getElementById('mobile-mainmenu-btn');
    const overflow = document.querySelector('#mobile-mainmenu ul');
    const quickItems = Array.from(inline.children);
    const search = document.getElementById('izzy-nav-search-button');
    const input = document.getElementById('izzy-nav-query');
    const clear = bar.querySelector('[data-search-clear]');
    const results = document.getElementById('izzy-nav-results');
    const status = bar.querySelector('[data-search-status]');
    const dock = matchMedia('(min-width: 992px)');
    const buttons = Array.from(bar.querySelectorAll('button[aria-controls]'))
        .filter(button => bar.contains(document.getElementById(button.getAttribute('aria-controls'))));
    const sidebar = document.getElementById('sidenavAccordion');
    let openButton = null;
    let hoverOpened = false;
    const userButton = document.getElementById('userDropdown');
    const accountHover = izzyHoverNavigation.schedule();
    let catalog = [];
    let matches = [];
    let selected = -1;
    let layoutFrame = 0;
    let permissionsReady = !bar.classList.contains('nav-loading');

    function allowed(link) {
        return link && !link.matches('.perm-hidden,.d-none,.ocultar,[hidden],[aria-disabled="true"]')
            && link.style.display !== 'none'
            && getComputedStyle(link).getPropertyValue('--izzy-nav-presentable').trim() !== '0';
    }

    function panelOf(button) {
        return document.getElementById(button.getAttribute('aria-controls'));
    }

    function close(restore = false) {
        accountHover.cancel();
        hoverOpened = false;
        if (!openButton) return;
        const button = openButton;
        openButton = null;
        panelOf(button).hidden = true;
        button.setAttribute('aria-expanded', 'false');
        if (button === search) {
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }
        if (restore) button.focus();
    }

    function positionPanel() {
        if (!openButton) return;
        const panel = panelOf(openButton);
        const right = bar.getBoundingClientRect().right - openButton.getBoundingClientRect().right;
        panel.style.setProperty('--panel-right', Math.max(8, right) + 'px');
        const clipped = bar.getBoundingClientRect().left + 8 - panel.getBoundingClientRect().left;
        if (clipped > 0) panel.style.setProperty('--panel-right', Math.max(8, right - clipped) + 'px');
    }

    function layoutLinks() {
        const focus = document.activeElement;
        const focusedItem = quickItems.find(item => item.contains(focus));
        const gap = parseFloat(getComputedStyle(inline).columnGap) || 0;
        let space = strip.clientWidth;
        let count = 0;
        let overflowCount = 0;
        bar.classList.add('is-measuring');
        if (dock.matches) inline.append(...quickItems);

        quickItems.forEach(item => {
            const link = item.querySelector('.link');
            if (!permissionsReady || !allowed(link)) {
                item.hidden = true;
                overflow.append(item);
                return;
            }
            item.hidden = false;
            const width = item.getBoundingClientRect().width + (count ? gap : 0);
            if (dock.matches && !overflowCount && width <= space) {
                space -= width;
                count++;
            } else {
                overflow.append(item);
                overflowCount++;
            }
        });
        bar.classList.remove('is-measuring');
        more.parentElement.classList.toggle('is-empty', overflowCount === 0);
        bar.querySelector('[data-quick-empty]').hidden = overflowCount > 0;
        if (openButton === more && dock.matches && !overflowCount) {
            close();
            inline.querySelector('li:not([hidden]) a')?.focus();
        } else if (focusedItem && !focusedItem.hidden) {
            if (focusedItem.parentElement === inline || openButton === more) focus.focus({preventScroll:true});
            else more.focus();
        }
        positionPanel();
    }

    function scheduleLayout() {
        if (layoutFrame) return;
        layoutFrame = requestAnimationFrame(() => {
            layoutFrame = 0;
            layoutLinks();
        });
    }

    const fold = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('es');
    const title = link => (link.querySelector('.menu-text')?.textContent || link.textContent).trim();
    const tones = {cyan:'#007b98',teal:'#087771',green:'#12834b',orange:'#a65b0d',violet:'#7046a2',indigo:'#5551a8',yellow:'#876200',red:'#ae243c',slate:'#526980',accounting:'#6d28d9'};

    function buildCatalog() {
        if (!permissionsReady) return [];
        const seen = new Set();
        const entries = [];
        const controls = new Map(Array.from(sidebar?.querySelectorAll('[data-sidebar-branch]') || [],
            link => [link.getAttribute('aria-controls'), link]));
        function add(link, groups) {
            if (!allowed(link) || !link.href) return;
            const action = link.hash === '#' || link.getAttribute('href') === '#';
            if (action && link.id !== 'marcarAsistencia') return;
            if (!action && (link.origin !== location.origin || !/^https?:$/.test(link.protocol))) return;
            const key = action ? link.id : link.pathname.replace(/\/+$/, '') + link.search;
            if (seen.has(key)) return;
            seen.add(key);
            const name = title(link);
            if (!name) return;
            entries.push({link, name, groups, folded:fold(name), context:fold(groups),
                glyph:link.querySelector('i')?.className || 'fas fa-link', ink:tones[link.dataset.sidebarTone]});
        }
        sidebar?.querySelectorAll('.link[href]:not([data-sidebar-branch])').forEach(link => {
            const parents = [];
            for (let group = link.closest('.collapse'); group; group = group.parentElement.closest('.collapse')) {
                const branch = controls.get(group.id);
                if (!allowed(branch)) return;
                parents.unshift(title(branch));
            }
            add(link, parents.join(' / ') || 'Módulos');
        });
        quickItems.forEach(item => add(item.querySelector('.link'), 'Accesos rápidos'));
        return entries;
    }

    function select(index, scroll = true) {
        selected = index;
        Array.from(results.children).forEach((row, i) => row.setAttribute('aria-selected', String(index === i)));
        if (index < 0) input.removeAttribute('aria-activedescendant');
        else {
            const row = results.children[index];
            input.setAttribute('aria-activedescendant', row.id);
            if (scroll) row.scrollIntoView({block:'nearest'});
        }
    }

    function paintSearch() {
        const query = fold(input.value.trim());
        const terms = query.split(/\s+/).filter(Boolean);
        matches = query ? catalog.filter(entry => terms.every(term => (entry.folded + ' ' + entry.context).includes(term)))
            .sort((a,b) => Number(b.folded.includes(query)) - Number(a.folded.includes(query))) : [];
        clear.hidden = !input.value;
        results.replaceChildren(...matches.map((entry, i) => {
            const row = document.createElement('li');
            row.id = 'izzy-nav-result-' + i;
            row.setAttribute('role','option');
            row.dataset.index = i;
            const icon = document.createElement('i');
            icon.className = entry.glyph;
            icon.setAttribute('aria-hidden','true');
            if (entry.ink) icon.style.setProperty('--nav-result-ink', entry.ink);
            const copy = document.createElement('span');
            const label = document.createElement('strong');
            const match = entry.folded.indexOf(query);
            if (match < 0) label.textContent = entry.name;
            else {
                const mark = document.createElement('mark');
                mark.textContent = entry.name.slice(match, match + query.length);
                label.append(entry.name.slice(0, match), mark, entry.name.slice(match + query.length));
            }
            const category = document.createElement('small');
            category.textContent = entry.groups;
            copy.append(label, category);
            row.append(icon, copy);
            return row;
        }));
        status.hidden = matches.length > 0;
        status.textContent = query ? 'No encontramos una opción autorizada para esa búsqueda.' : 'Escribe para encontrar una opción de navegación.';
        input.setAttribute('aria-expanded', String(matches.length > 0));
        select(matches.length ? 0 : -1, false);
    }

    function navigate(index) {
        const entry = matches[index];
        if (!entry || !permissionsReady || !allowed(entry.link)) return;
        close(true);
        entry.link.click();
    }

    function open(button, byHover = false) {
        close();
        document.dispatchEvent(new Event('izzy:top-panel-open'));
        openButton = button;
        hoverOpened = byHover;
        panelOf(button).hidden = false;
        button.setAttribute('aria-expanded','true');
        positionPanel();
        if (button === search) {
            catalog = buildCatalog();
            paintSearch();
            input.focus();
        }
    }
    for (const button of buttons) {
        button.addEventListener('click', event => {
            event.preventDefault();
            if (openButton === button) {
                if (hoverOpened) hoverOpened = false;
                else close();
                return;
            }
            open(button);
        });
    }
    const accountPanel = panelOf(userButton);
    const inAccount = target => target instanceof Node && (userButton.contains(target) || accountPanel.contains(target));
    userButton.addEventListener('pointerenter', event => {
        if (!izzyHoverNavigation.isMouse(event)) return;
        accountHover.cancelClose();
        if (!openButton) accountHover.open(() => {
            if (!openButton && !document.querySelector('.modal.show, .swal-overlay--show-modal')) open(userButton, true);
        });
    });
    accountPanel.addEventListener('pointerenter', event => {
        if (izzyHoverNavigation.isMouse(event)) accountHover.cancelClose();
    });
    function leaveAccount(event) {
        if (!izzyHoverNavigation.isMouse(event) || inAccount(event.relatedTarget)) return;
        accountHover.cancelOpen();
        if (hoverOpened && !accountPanel.contains(document.activeElement)) {
            accountHover.close(() => {
                if (hoverOpened && !accountPanel.contains(document.activeElement)) close();
            });
        }
    }
    userButton.addEventListener('pointerleave', leaveAccount);
    accountPanel.addEventListener('pointerleave', leaveAccount);

    input.addEventListener('input', paintSearch);
    input.addEventListener('keydown', event => {
        if (!matches.length) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            select((selected + matches.length + (event.key === 'ArrowDown' ? 1 : -1)) % matches.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            navigate(selected);
        }
    });
    clear.addEventListener('click', () => { input.value = ''; paintSearch(); input.focus(); });
    results.addEventListener('click', event => {
        const row = event.target.closest('[data-index]');
        if (row) navigate(Number(row.dataset.index));
    });
    document.addEventListener('click', event => {
        if (!openButton) return;
        if (openButton.contains(event.target)) return;
        if (openButton.id === 'userDropdown' &&
            event.target.closest('#ver-pin-usuario, .popover')) return;
        if (!panelOf(openButton).contains(event.target) ||
            event.target.closest('.izzy-user-panel .dropdown-item, .izzy-quick-panel a')) close();
    });
    document.addEventListener('keydown', event => {
        if (openButton && event.key === 'Escape' && !event.defaultPrevented) {
            event.preventDefault();
            close(true);
        }
    }, true);
    document.addEventListener('izzy:sidebar-open', () => close());
    $(document).on('show.bs.modal', () => close());
    document.addEventListener('izzy:nav-permissions-start', () => {
        permissionsReady = false;
        more.disabled = search.disabled = true;
        close();
        layoutLinks();
    });
    document.addEventListener('izzy:nav-permissions-ready', () => {
        permissionsReady = true;
        more.disabled = search.disabled = false;
        layoutLinks();
    });
    new ResizeObserver(scheduleLayout).observe(strip);
    window.addEventListener('resize', () => {
        scheduleLayout();
        if (openButton === search) {
            catalog = buildCatalog();
            paintSearch();
        }
    });
    document.fonts?.ready.then(scheduleLayout);
    more.disabled = search.disabled = !permissionsReady;
    layoutLinks();
})();
