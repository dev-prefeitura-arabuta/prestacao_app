<script>
    // Ordenação clicável das colunas de #auditTable (texto, número ou data via data-sort-value).
    (function() {
        const tbody = document.querySelector('#auditTable tbody');
        const allRows = Array.from(document.querySelectorAll('#auditTable tbody tr')).filter(
            r => !r.querySelector('.empty-state')
        );
        const sortableHeaders = Array.from(document.querySelectorAll('#auditTable thead th.sortable'));

        let sortCol = null;
        let sortDir = 'asc';

        function cellValue(row, col) {
            const cell = row.children[col];
            if (!cell) return '';
            return cell.hasAttribute('data-sort-value') ? cell.getAttribute('data-sort-value') : cell.textContent.trim();
        }

        sortableHeaders.forEach(function(th) {
            th.addEventListener('click', function() {
                const col = parseInt(this.getAttribute('data-col'), 10);
                const type = this.getAttribute('data-sort-type') || 'text';

                if (sortCol === col) {
                    sortDir = (sortDir === 'asc') ? 'desc' : 'asc';
                } else {
                    sortCol = col;
                    sortDir = 'asc';
                }

                sortableHeaders.forEach(function(h) {
                    h.classList.remove('sort-asc', 'sort-desc');
                    const ind = h.querySelector('.sort-indicator');
                    if (ind) ind.textContent = '↕';
                });

                this.classList.add(sortDir === 'asc' ? 'sort-asc' : 'sort-desc');
                const activeInd = this.querySelector('.sort-indicator');
                if (activeInd) activeInd.textContent = sortDir === 'asc' ? '↑' : '↓';

                allRows.sort(function(a, b) {
                    const valA = cellValue(a, col);
                    const valB = cellValue(b, col);
                    let cmp;
                    if (type === 'number' || type === 'date') {
                        cmp = (parseFloat(valA) || 0) - (parseFloat(valB) || 0);
                    } else {
                        cmp = valA.localeCompare(valB, 'pt-BR', { sensitivity: 'base', numeric: true });
                    }
                    return sortDir === 'asc' ? cmp : -cmp;
                });

                if (tbody) {
                    allRows.forEach(row => tbody.appendChild(row));
                    const noResults = document.getElementById('noResults');
                    if (noResults) tbody.appendChild(noResults);
                }
            });
        });
    })();
</script>
