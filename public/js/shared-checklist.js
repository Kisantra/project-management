(() => {
    const projects = [...document.querySelectorAll('[data-project]')];
    const groups = [...document.querySelectorAll('[data-group]')];
    const buttons = [...document.querySelectorAll('[data-filter]')];
    const search = document.querySelector('#search');
    const download = document.querySelector('.export');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let active = '';
    let saving = 0;
    projects.forEach((row) => {
        row.dataset.search = [
            row.querySelector('.ident').textContent,
            row.closest('section').dataset.group,
        ]
            .join(' ')
            .toLocaleLowerCase('id-ID');
    });

    function filter() {
        const query = search.value.trim().toLocaleLowerCase('id-ID');
        const counts = new Map();
        let visible = 0;
        projects.forEach((row) => {
            const choice = row.dataset.choice;
            counts.set(choice, (counts.get(choice) || 0) + 1);
            row.hidden =
                (active !== '' && choice !== active) ||
                !row.dataset.search.includes(query);
            if (!row.hidden) visible++;
        });
        groups.forEach((group) => {
            const n = group.querySelectorAll(
                '[data-project]:not([hidden])',
            ).length;
            group.hidden = n === 0;
            group.querySelector('[data-group-count]').textContent = n;
        });
        buttons.forEach((button) => {
            button.querySelector('b').textContent = button.dataset.filter
                ? counts.get(button.dataset.filter) || 0
                : projects.length;
            button.setAttribute(
                'aria-pressed',
                String(button.dataset.filter === active),
            );
        });
        document.querySelector('#empty').hidden = visible !== 0;
    }

    search.addEventListener('input', filter);
    buttons.forEach((button) =>
        button.addEventListener('click', () => {
            active = button.dataset.filter;
            filter();
        }),
    );
    download.addEventListener('click', (event) => {
        if (saving) event.preventDefault();
    });
    window.addEventListener('beforeunload', (event) => {
        if (saving) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    projects.forEach((row) => {
        const select = row.querySelector('select');
        const feedback = row.querySelector('.feedback');
        select.disabled = false;
        select.addEventListener('change', async () => {
            select.disabled = true;
            saving++;
            download.setAttribute('aria-disabled', 'true');
            feedback.classList.remove('problem');
            feedback.textContent = 'Menyimpan…';
            try {
                const response = await fetch(row.dataset.url, {
                    method: document.querySelector('#groups').dataset.updateMethod,
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        choice: select.value,
                        version: Number(row.dataset.version),
                    }),
                });
                if (!response.ok && response.status !== 409) {
                    throw new Error(
                        response.status === 419
                            ? 'Sesi berakhir. Muat ulang halaman.'
                            : 'Belum tersimpan. Pilih kembali untuk mencoba lagi.',
                    );
                }
                const result = await response.json();
                row.dataset.choice = select.value = result.choice;
                row.dataset.version = String(result.version);
                feedback.classList.toggle('problem', result.conflict);
                feedback.textContent = result.conflict
                    ? 'Rekan tim baru mengubah pilihan. Periksa pilihan terbaru.'
                    : 'Tersimpan';
                filter();
            } catch (error) {
                select.value = row.dataset.choice;
                feedback.classList.add('problem');
                feedback.textContent =
                    error instanceof TypeError
                        ? 'Koneksi terputus. Periksa jaringan lalu pilih kembali.'
                        : error.message;
            } finally {
                select.disabled = false;
                saving--;
                if (!saving) download.removeAttribute('aria-disabled');
            }
        });
    });
})();
