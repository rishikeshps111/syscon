window.initReportColumnOrder = function (container, onChange) {
    let dragged = null;

    function refresh() {
        let position = 0;
        container.querySelectorAll('.report-column-option').forEach(function (item) {
            const checked = item.querySelector('input[type="checkbox"]').checked;
            item.classList.toggle('is-selected', checked);
            item.querySelector('.report-column-position').textContent = checked ? String(++position) : '–';
        });
        onChange();
    }

    function moveTo(target, clientY) {
        if (!dragged || !target || dragged === target || !container.contains(target)) return;
        const after = clientY > target.getBoundingClientRect().top + target.offsetHeight / 2;
        container.insertBefore(dragged, after ? target.nextSibling : target);
    }

    container.querySelectorAll('.report-column-option').forEach(function (item) {
        const handle = document.createElement('span');
        handle.className = 'report-column-handle';
        handle.draggable = true;
        handle.tabIndex = 0;
        handle.setAttribute('role', 'button');
        handle.setAttribute('aria-label', 'Move column. Use arrow keys or drag to reorder.');
        handle.title = 'Drag or use Up and Down arrow keys to move';
        handle.innerHTML = '<span aria-hidden="true">⠿</span>';
        handle.addEventListener('click', function (event) { event.preventDefault(); });
        handle.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
            event.preventDefault();
            const neighbour = event.key === 'ArrowUp' ? item.previousElementSibling : item.nextElementSibling;
            if (!neighbour) return;
            container.insertBefore(item, event.key === 'ArrowUp' ? neighbour : neighbour.nextSibling);
            handle.focus();
            refresh();
        });
        handle.addEventListener('pointerdown', function (event) {
            if (event.pointerType !== 'touch') return;
            event.preventDefault();
            dragged = item;
            handle.setPointerCapture(event.pointerId);
            item.classList.add('report-column-dragging');
        });
        handle.addEventListener('pointermove', function (event) {
            if (event.pointerType !== 'touch' || dragged !== item) return;
            const target = document.elementFromPoint(event.clientX, event.clientY)?.closest('.report-column-option');
            moveTo(target, event.clientY);
            const bounds = container.getBoundingClientRect();
            if (event.clientY < bounds.top + 35) container.scrollTop -= 12;
            if (event.clientY > bounds.bottom - 35) container.scrollTop += 12;
        });
        function endTouch(event) {
            if (event.pointerType !== 'touch' || dragged !== item) return;
            item.classList.remove('report-column-dragging');
            dragged = null;
            refresh();
        }
        handle.addEventListener('pointerup', endTouch);
        handle.addEventListener('pointercancel', endTouch);
        const position = document.createElement('span');
        position.className = 'report-column-position';
        position.setAttribute('aria-hidden', 'true');
        item.prepend(position);
        item.prepend(handle);
    });

    container.addEventListener('change', refresh);
    container.addEventListener('dragstart', function (event) {
        const handle = event.target.closest('.report-column-handle');
        if (!handle) return;
        dragged = handle.closest('.report-column-option');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', dragged.querySelector('input').value);
        dragged.classList.add('report-column-dragging');
    });
    container.addEventListener('dragover', function (event) {
        const target = event.target.closest('.report-column-option');
        if (!dragged || !target || dragged === target || !container.contains(target)) return;
        event.preventDefault();
        moveTo(target, event.clientY);
    });
    container.addEventListener('drop', function (event) {
        if (dragged) event.preventDefault();
        refresh();
    });
    container.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('report-column-dragging');
        dragged = null;
        refresh();
    });
    refresh();
};
