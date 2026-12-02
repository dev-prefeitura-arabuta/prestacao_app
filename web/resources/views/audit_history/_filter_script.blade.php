<script>
    // Filtros client-side de #auditTable. Cada controle com [data-filter] restringe as linhas tr[data-row]:
    //   text → busca no texto da linha (sem acento/caixa) · attr → igualdade com data-<data-attr> da linha
    //   days → data-ts dentro dos últimos N dias ("0" = hoje) · from / to → data-ts no intervalo de datas.
    (function() {
        const rows = Array.from(document.querySelectorAll('#auditTable tbody tr[data-row]'));
        const controls = Array.from(document.querySelectorAll('[data-filter]'));
        const noResults = document.getElementById('noResults');
        const counter = document.getElementById('resultCount');
        const clearBtn = document.getElementById('clearFilters');
        if (rows.length === 0) return;

        function norm(s) {
            return (s || '').toLocaleLowerCase('pt-BR').normalize('NFD').replace(/[̀-ͯ]/g, '');
        }
        function dayStart(isoDate) {
            return new Date(isoDate + 'T00:00:00').getTime() / 1000;
        }

        // Texto pesquisável calculado uma vez por linha.
        rows.forEach(function(row) { row._search = norm(row.textContent); });

        function matches(row, control) {
            const value = control.value;
            if (value === '') return true;
            const ts = Number(row.dataset.ts || 0);
            switch (control.dataset.filter) {
                case 'text':
                    return row._search.includes(norm(value.trim()));
                case 'attr':
                    return (row.dataset[control.dataset.attr] || '') === value;
                case 'days': {
                    const n = Number(value);
                    const today = new Date(); today.setHours(0, 0, 0, 0);
                    return ts >= today.getTime() / 1000 - n * 86400;
                }
                case 'from':
                    return ts >= dayStart(value);
                case 'to':
                    return ts < dayStart(value) + 86400;
                default:
                    return true;
            }
        }

        function apply() {
            let visible = 0;
            rows.forEach(function(row) {
                const show = controls.every(function(c) { return matches(row, c); });
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (noResults) noResults.style.display = visible === 0 ? '' : 'none';
            if (counter) counter.textContent = visible === rows.length
                ? rows.length + ' ' + (rows.length === 1 ? 'registro' : 'registros')
                : visible + ' de ' + rows.length;
            if (clearBtn) clearBtn.style.visibility = controls.some(function(c) { return c.value !== ''; }) ? 'visible' : 'hidden';
        }

        controls.forEach(function(c) {
            c.addEventListener(c.tagName === 'SELECT' || c.type === 'date' ? 'change' : 'input', apply);
        });
        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                controls.forEach(function(c) { c.value = ''; });
                apply();
            });
        }
        apply();
    })();
</script>
