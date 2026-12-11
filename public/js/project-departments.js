(() => {
    const rows = Array.from(document.querySelectorAll('[data-project]'));
    if (!rows.length) return;

    const search = document.querySelector('#search');
    const filter = document.querySelector('#filter');
    const apply = document.querySelector('#apply');
    const reset = document.querySelector('#reset');
    const result = document.querySelector('#result');
    const status = document.querySelector('.action-status');
    const sections = Array.from(document.querySelectorAll('[data-group]'));
    const scopes = Array.from(document.querySelectorAll('[data-scope]'));
    const sopToggle = document.querySelector('#sop-toggle');
    const selectResults = document.querySelector('#select-results');
    const bulkBar = document.querySelector('#bulk-bar');
    const bulkDepartment = document.querySelector('#bulk-department');
    const clearSelection = document.querySelector('#clear-selection');
    const selected = new Set();
    const visibleGroups = new Map();
    const drafts = new Set();
    let scope = 'all';
    let saving = false;

    const menu = document.querySelector('#department-menu');
    const menuSearch = document.querySelector('#menu-search');
    const list = document.querySelector('#department-options');
    const options = Array.from(list.children);
    const labels = new Map(options.map(option => [option.dataset.value, option.querySelector('span').textContent]));
    let opener = null;
    let highlighted = null;

    function showStatus(message = '', state = 'idle') {
        status.classList.toggle('has-drafts', drafts.size > 0);
        status.classList.toggle('problem', state === 'error');
        document.querySelector('#pending').textContent = drafts.size
            ? `${drafts.size} perubahan belum diterapkan`
            : state === 'saved' ? 'Perubahan tersimpan' : 'Belum ada perubahan';
        result.textContent = message || 'Perubahan disimpan setelah kamu klik Apply.';
        apply.querySelector('span').textContent = saving ? 'Menyimpan…' : 'Apply';
        apply.disabled = reset.disabled = saving || drafts.size === 0;
    }

    function setValue(button, value) {
        button.value = value;
        button.querySelector('[data-label]').textContent = labels.get(value);
    }

    function markDraft(row) {
        const changed = row.querySelector('[data-picker]').value !== row.dataset.original;
        if (changed) drafts.add(row);
        else drafts.delete(row);
        row.classList.toggle('changed', changed);
        row.querySelector('[data-draft]').hidden = !changed;
    }

    function selectRow(row, checked) {
        if (checked) selected.add(row);
        else selected.delete(row);
        row.querySelector('[data-select-row]').checked = checked;
        row.classList.toggle('is-selected', checked);
    }

    function syncCheckbox(input, count, total) {
        input.checked = total > 0 && count === total;
        input.indeterminate = count > 0 && count < total;
        input.disabled = saving || total === 0;
    }

    function updateSelection() {
        let visible = 0;
        let selectedVisible = 0;
        for (const [section, matches] of visibleGroups) {
            const count = matches.reduce((sum, row) => sum + Number(selected.has(row)), 0);
            syncCheckbox(section.querySelector('[data-select-group]'), count, matches.length);
            visible += matches.length;
            selectedVisible += count;
        }
        syncCheckbox(selectResults, selectedVisible, visible);
        bulkBar.hidden = selected.size === 0;
        bulkDepartment.disabled = saving || selected.size === 0;
        clearSelection.disabled = saving;
        document.querySelector('#selection-count').textContent = `${selected.size} proyek dipilih`;
        const hidden = selected.size - selectedVisible;
        const note = document.querySelector('#selection-hidden');
        note.hidden = hidden === 0;
        note.textContent = hidden ? `${hidden} di luar hasil filter` : '';
    }

    function filterRows() {
        const query = search.value.trim().toLocaleLowerCase('id-ID');
        let visible = 0;
        let matching = 0;
        const counts = new Map();
        for (const section of sections) {
            const matches = [];
            for (const row of section.querySelectorAll('[data-project]')) {
                row.hidden = !row.dataset.search.includes(query)
                    || (filter.value !== 'all' && row.dataset.original !== filter.value);
                if (!row.hidden) matches.push(row);
            }
            const count = matches.length;
            counts.set(section.dataset.group, count);
            matching += count;
            section.hidden = count === 0 || (scope !== 'all' && section.dataset.group !== scope);
            visibleGroups.set(section, section.hidden ? [] : matches);
            if (!section.hidden) visible += count;
            section.querySelector('[data-count]').textContent = count;
        }
        for (const button of scopes) {
            button.setAttribute('aria-pressed', String(button.dataset.scope === scope));
            button.querySelector('b').textContent = button.dataset.scope === 'all' ? matching : counts.get(button.dataset.scope);
        }
        document.querySelector('#visible-count').textContent = `${visible} proyek`;
        document.querySelector('#empty').hidden = visible !== 0;
        updateSelection();
    }

    function selectScope(button) {
        scope = button.dataset.scope;
        document.querySelector('#sop-selection').textContent = button.querySelector('span').textContent;
        if (sopToggle.getAttribute('aria-expanded') === 'true') {
            sopToggle.setAttribute('aria-expanded', 'false');
            sopToggle.focus({ preventScroll: true });
        }
        filterRows();
        const roster = document.querySelector('#roster');
        if (roster.getBoundingClientRect().top < 0) roster.scrollIntoView({ block: 'start' });
    }

    function closeMenu(restoreFocus = false) {
        if (!opener) return;
        const button = opener;
        opener = null;
        menu.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        menuSearch.removeAttribute('aria-activedescendant');
        if (restoreFocus) button.focus({ preventScroll: true });
    }

    function placeMenu() {
        if (!opener) return;
        const anchor = opener.getBoundingClientRect();
        const view = window.visualViewport;
        const left = view?.offsetLeft ?? 0;
        const top = view?.offsetTop ?? 0;
        const width = view?.width ?? document.documentElement.clientWidth;
        const height = view?.height ?? window.innerHeight;
        const gap = 6, margin = 8;
        const roomBelow = top + height - anchor.bottom - margin - gap;
        const roomAbove = anchor.top - top - margin - gap;
        const heightLimit = width > 600 ? 440 : 350;
        const flip = roomBelow < heightLimit && roomAbove > roomBelow;
        const menuWidth = Math.min(Math.max(264, anchor.width), width - 2 * margin);
        menu.style.width = menuWidth + 'px';
        menu.style.maxHeight = Math.min(heightLimit, height - 2 * margin, Math.max(160, flip ? roomAbove : roomBelow)) + 'px';
        menu.style.left = Math.max(left + margin, Math.min(anchor.right - menuWidth, left + width - menuWidth - margin)) + 'px';
        const menuTop = flip ? anchor.top - gap - menu.offsetHeight : anchor.bottom + gap;
        menu.style.top = Math.max(top + margin, Math.min(menuTop, top + height - menu.offsetHeight - margin)) + 'px';
    }

    function highlight(option, scroll = true) {
        highlighted?.classList.remove('highlighted');
        highlighted = option;
        if (!option) {
            menuSearch.removeAttribute('aria-activedescendant');
            return;
        }
        option.classList.add('highlighted');
        menuSearch.setAttribute('aria-activedescendant', option.id);
        if (scroll) {
            const bounds = list.getBoundingClientRect();
            const item = option.getBoundingClientRect();
            if (item.top < bounds.top) list.scrollTop -= bounds.top - item.top;
            else if (item.bottom > bounds.bottom) list.scrollTop += item.bottom - bounds.bottom;
        }
    }

    function filterOptions() {
        const query = menuSearch.value.trim().toLocaleLowerCase('id-ID');
        for (const option of options) {
            const value = option.dataset.value;
            option.hidden = (value === 'all' && opener !== filter)
                || !labels.get(value).toLocaleLowerCase('id-ID').includes(query);
            option.setAttribute('aria-selected', String(value === opener.value));
        }
        const matches = options.filter(option => !option.hidden);
        document.querySelector('#no-options').hidden = matches.length > 0;
        placeMenu();
        highlight(matches.find(option => option.dataset.value === opener.value) ?? matches[0]);
    }

    function openMenu(button) {
        if (button === opener) return closeMenu(true);
        closeMenu();
        opener = button;
        button.setAttribute('aria-expanded', 'true');
        let title = button === filter ? 'Filter departemen saat ini' : 'Pilih departemen';
        if (button === bulkDepartment) {
            const values = new Set(Array.from(selected, row => row.querySelector('[data-picker]').value));
            button.value = values.size === 1 ? values.values().next().value : 'mixed';
            title = `Departemen untuk ${selected.size} proyek`;
        }
        document.querySelector('#menu-title').textContent = title;
        menu.hidden = false;
        menuSearch.value = '';
        filterOptions();
        if (highlighted) {
            const item = highlighted.getBoundingClientRect();
            list.scrollTop += item.top - list.getBoundingClientRect().top - (list.clientHeight - item.height) / 2;
        }
        menuSearch.focus({ preventScroll: true });
    }

    function choose(option) {
        if (!opener || !option || option.hidden) return;
        const button = opener;
        const value = option.dataset.value;
        closeMenu(true);
        if (button === bulkDepartment) {
            let changed = 0;
            for (const row of selected) {
                const picker = row.querySelector('[data-picker]');
                if (picker.value === value) continue;
                setValue(picker, value);
                markDraft(row);
                changed++;
            }
            showStatus(changed ? '' : 'Departemen pilihan untuk semua proyek yang dipilih sudah sesuai.');
            return;
        }
        setValue(button, value);
        if (button === filter) return filterRows();
        markDraft(button.closest('[data-project]'));
        showStatus();
    }

    const pickers = Array.from(document.querySelectorAll('[data-picker]'));
    for (const button of pickers) {
        button.disabled = false;
        button.addEventListener('click', () => openMenu(button));
        button.addEventListener('keydown', event => {
            if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                openMenu(button);
            }
        });
    }

    menuSearch.addEventListener('input', filterOptions);
    menuSearch.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Tab') return closeMenu(true);
        if (!['ArrowDown', 'ArrowUp', 'Enter', 'Escape'].includes(event.key)) return;
        event.preventDefault();
        if (event.key === 'Escape') return closeMenu(true);
        if (event.key === 'Enter') return choose(highlighted);
        const matches = options.filter(option => !option.hidden);
        const next = matches.indexOf(highlighted) + (event.key === 'ArrowDown' ? 1 : -1);
        highlight(matches[Math.max(0, Math.min(next, matches.length - 1))]);
    });
    list.addEventListener('pointermove', event => {
        const option = event.target.closest('[role=option]');
        if (option && event.pointerType === 'mouse') highlight(option, false);
    });
    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => choose(event.target.closest('[role=option]')));
    document.addEventListener('pointerdown', event => {
        if (!menu.contains(event.target) && !opener?.contains(event.target)) closeMenu();
        if (!event.target.closest('.index')) sopToggle.setAttribute('aria-expanded', 'false');
    });
    document.addEventListener('focusin', event => {
        if (!menu.contains(event.target) && event.target !== opener) closeMenu();
    });
    window.addEventListener('resize', placeMenu);
    window.visualViewport?.addEventListener('resize', placeMenu);
    window.visualViewport?.addEventListener('scroll', placeMenu);
    window.addEventListener('scroll', () => {
        if (!opener) return;
        const anchor = opener.getBoundingClientRect();
        if (anchor.bottom < 0 || anchor.top > window.innerHeight) closeMenu();
        else placeMenu();
    }, { passive: true });

    for (const row of rows) {
        row.querySelector('[data-select-row]').disabled = false;
        row.dataset.search = [
            row.querySelector('h4').textContent, row.querySelector('.ident p').textContent,
            row.closest('section').dataset.sop,
        ].join(' ').toLocaleLowerCase('id-ID');
    }
    document.querySelector('#roster').addEventListener('change', ({ target }) => {
        if (saving) return;
        if (target.matches('[data-select-row]')) {
            selectRow(target.closest('[data-project]'), target.checked);
        } else if (target.matches('[data-select-group]')) {
            for (const row of visibleGroups.get(target.closest('[data-group]'))) selectRow(row, target.checked);
        } else if (target === selectResults) {
            for (const matches of visibleGroups.values()) {
                for (const row of matches) selectRow(row, target.checked);
            }
        } else return;
        updateSelection();
    });
    clearSelection.addEventListener('click', () => {
        for (const row of selected) selectRow(row, false);
        updateSelection();
        (selectResults.disabled ? search : selectResults).focus();
    });
    search.addEventListener('input', filterRows);
    scopes.forEach(button => button.addEventListener('click', () => selectScope(button)));
    sopToggle.addEventListener('click', () => {
        sopToggle.setAttribute('aria-expanded', String(sopToggle.getAttribute('aria-expanded') !== 'true'));
    });
    document.querySelector('.index').addEventListener('keydown', event => {
        if (event.key === 'Escape' && sopToggle.getAttribute('aria-expanded') === 'true') {
            sopToggle.setAttribute('aria-expanded', 'false');
            sopToggle.focus();
        }
    });
    document.querySelector('#clear-filters').addEventListener('click', () => {
        search.value = '';
        setValue(filter, 'all');
        selectScope(scopes[0]);
        search.focus();
    });

    reset.addEventListener('click', () => {
        for (const row of drafts) {
            setValue(row.querySelector('[data-picker]'), row.dataset.original);
            markDraft(row);
        }
        showStatus();
    });

    window.addEventListener('beforeunload', event => {
        if (drafts.size) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    apply.addEventListener('click', async () => {
        if (saving || !drafts.size) return;
        const changes = Array.from(drafts, row => ({
            id: Number(row.dataset.project),
            original_department_id: row.dataset.original ? Number(row.dataset.original) : null,
            department_id: Number(row.querySelector('[data-picker]').value) || null,
        }));
        saving = true;
        closeMenu();
        for (const button of pickers) button.disabled = true;
        for (const row of rows) row.querySelector('[data-select-row]').disabled = true;
        updateSelection();
        showStatus();
        let message;
        let problem = false;
        try {
            const response = await fetch(window.location.href, {
                method: 'PATCH',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ changes }),
            });
            if (response.status === 409) throw new Error((await response.json()).message);
            if (response.status === 419) throw new Error('Sesi berakhir. Muat ulang halaman.');
            if (response.status !== 204) throw new Error('Perubahan belum dapat dikonfirmasi. Coba klik Apply lagi.');

            for (const row of drafts) {
                const value = row.querySelector('[data-picker]').value;
                row.dataset.original = value;
                row.querySelector('[data-current]').textContent = labels.get(value);
                markDraft(row);
            }
            for (const row of selected) selectRow(row, false);
            filterRows();
            message = `Departemen untuk ${changes.length} proyek sudah tersimpan.`;
        } catch (error) {
            problem = true;
            message = error instanceof TypeError ? 'Periksa koneksi, lalu klik Apply lagi.' : error.message;
        } finally {
            saving = false;
            for (const button of pickers) button.disabled = false;
            for (const row of rows) row.querySelector('[data-select-row]').disabled = false;
            updateSelection();
            showStatus(message, problem ? 'error' : 'saved');
        }
    });
    filterRows();
})();
