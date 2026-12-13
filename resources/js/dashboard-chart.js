const selector = 'canvas[data-dashboard-line]';
const charts = new Map();

function draw(canvas) {
    const rows = JSON.parse(canvas.dataset.dashboardLine);
    const context = canvas.getContext('2d');
    const { width, height } = canvas.getBoundingClientRect();

    if (!context || width === 0 || height === 0) {
        return;
    }

    const ratio = window.devicePixelRatio || 1;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    context.scale(ratio, ratio);

    const left = 32;
    const top = 12;
    const bottom = height - 23;
    const plotWidth = width - left - 12;
    const plotHeight = bottom - top;
    const max = Math.max(...rows.flatMap(row => [row.first, row.second]), 1);
    const step = Math.max(1, Math.ceil(max / 4));
    const scale = step * 4;
    const color = getComputedStyle(canvas).color;
    const x = index => left + (plotWidth * index / Math.max(rows.length - 1, 1));
    const y = value => bottom - (plotHeight * value / scale);

    context.font = '11px system-ui, sans-serif';
    context.fillStyle = color;
    context.textBaseline = 'middle';
    context.textAlign = 'right';

    for (let tick = 0; tick <= scale; tick += step) {
        const pos = y(tick);
        context.globalAlpha = 0.19;
        context.strokeStyle = color;
        context.beginPath();
        context.moveTo(left, pos);
        context.lineTo(width, pos);
        context.stroke();
        context.globalAlpha = 1;
        context.fillText(String(tick), left - 7, pos, left - 11);
    }

    context.textAlign = 'center';
    rows.forEach((row, index) => {
        const maxWidth = rows.length > 4 ? plotWidth / rows.length + 4 : plotWidth / rows.length;
        const center = Math.min(Math.max(x(index), maxWidth / 2), width - maxWidth / 2);
        context.fillText(row.label, center, height - 9, maxWidth);
    });

    for (const [key, stroke, fill] of [
        ['first', '#3b82f6', 'rgba(59,130,246,0.12)'],
        ['second', '#10b981', 'rgba(16,185,129,0.09)'],
    ]) {
        const path = new Path2D();
        rows.forEach((row, index) => {
            if (index === 0) {
                path.moveTo(x(index), y(row[key]));
            } else {
                path.lineTo(x(index), y(row[key]));
            }
        });

        const area = new Path2D(path);
        area.lineTo(x(rows.length - 1), bottom);
        area.lineTo(x(0), bottom);
        area.closePath();
        context.fillStyle = fill;
        context.fill(area);
        context.strokeStyle = stroke;
        context.lineWidth = 2.5;
        context.lineJoin = 'round';
        context.stroke(path);

        context.fillStyle = stroke;
        rows.forEach((row, index) => {
            context.beginPath();
            context.arc(x(index), y(row[key]), 2.5, 0, Math.PI * 2);
            context.fill();
        });
    }
}

function syncCharts() {
    for (const [canvas, observer] of charts) {
        if (!canvas.isConnected) {
            observer.disconnect();
            charts.delete(canvas);
        }
    }

    for (const canvas of document.querySelectorAll(selector)) {
        if (!charts.has(canvas)) {
            const observer = new ResizeObserver(() => draw(canvas));
            observer.observe(canvas);
            charts.set(canvas, observer);
        }
    }
}

const changes = new MutationObserver(records => {
    let needsSync = false;

    for (const record of records) {
        if (record.type === 'attributes') {
            draw(record.target);
        } else if ([...record.addedNodes, ...record.removedNodes]
            .some(node => node instanceof Element && (node.matches(selector) || node.querySelector(selector)))) {
            needsSync = true;
        }
    }

    if (needsSync) {
        syncCharts();
    }
});

changes.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['data-dashboard-line'],
    childList: true,
    subtree: true,
});
syncCharts();
