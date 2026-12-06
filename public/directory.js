for (const link of document.querySelectorAll('[data-directory-map-url]')) {
    link.href = link.dataset.directoryMapUrl;
}

const normalize = (value) => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replaceAll('œ', 'oe').trim();

for (const directory of document.querySelectorAll('[data-directory]')) {
    const form = directory.querySelector('[data-directory-filters]');
    const count = directory.querySelector('[data-directory-count]');
    const empty = directory.querySelector('[data-directory-empty]');
    const toggle = directory.querySelector('[data-directory-map-toggle]');
    const panel = directory.querySelector('[data-directory-map]');
    const cards = [...directory.querySelectorAll('[data-directory-entry]')];
    const query = form.elements.namedItem('directory_q');
    const category = form.elements.namedItem('directory_category');
    const searchable = cards.map((card) => ({
        card,
        text: normalize(Array.from(card.children, (element) => element.textContent).join(' ')),
    }));
    let renderMap;
    let loadingMap;
    let selected = new URLSearchParams(location.search).get('entry');

    function visiblePlaces() {
        return cards.filter((card) => !card.hidden && card.dataset.latitude !== undefined);
    }

    function filter() {
        const words = normalize(query.value).split(/\s+/).filter(Boolean);
        let matches = 0;
        for (const { card, text } of searchable) {
            card.hidden =
                !!(category?.value && card.dataset.category !== category.value) ||
                !words.every((word) => text.includes(word));
            if (!card.hidden) ++matches;
        }
        count.textContent = count.dataset[matches === 1 ? 'singular' : 'plural'].replace('__count__', matches);
        empty.hidden = matches !== 0;
        if (panel && !panel.hidden) renderMap?.(visiblePlaces());
    }

    form.dataset.localFilter = '';
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        filter();
    });
    query.addEventListener('input', filter);
    category?.addEventListener('change', filter);

    if (toggle && panel) {
        const canvas = panel.querySelector('[data-directory-map-canvas]');
        const error = panel.querySelector('[data-directory-map-error]');
        const noPlaces = panel.querySelector('[data-directory-map-empty]');

        async function openMap(open) {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
            toggle.textContent = open ? toggle.dataset.hide : toggle.dataset.show;
            if (!open) return;
            try {
                loadingMap ??= initializeMap(canvas, error, noPlaces);
                renderMap = await loadingMap;
                if (panel.hidden) return;
                renderMap(visiblePlaces(), selected);
                selected = null;
            } catch {
                loadingMap = null;
                error.hidden = false;
            }
        }

        toggle.hidden = false;
        toggle.addEventListener('click', (event) => {
            event.preventDefault();
            void openMap(panel.hidden);
        });
        if (location.hash === '#carte' || location.hash === '#directory-map') void openMap(true);
        window.addEventListener('hashchange', () => {
            if (location.hash === '#carte' || location.hash === '#directory-map') void openMap(true);
        });
    }
}

async function initializeMap(canvas, error, noPlaces) {
    await Promise.all([
        import('./vendor/leaflet/leaflet.js'),
        new Promise((resolve, reject) => {
            const css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = new URL('./vendor/leaflet/leaflet.css', import.meta.url);
            css.onload = resolve;
            css.onerror = () => {
                css.remove();
                reject();
            };
            document.head.append(css);
        }),
    ]);
    const L = globalThis.L;
    const map = L.map(canvas, { scrollWheelZoom: false });
    map.setView([0, 0], 2);
    map.attributionControl.setPrefix(false);
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
    tiles.on('tileerror', () => {
        error.hidden = false;
    });
    tiles.on('tileload', () => {
        error.hidden = true;
    });
    const markers = L.featureGroup().addTo(map);

    return (places, selected) => {
        markers.clearLayers();
        noPlaces.hidden = places.length > 0;
        map.invalidateSize();
        if (!places.length) return;

        const groups = new Map();
        for (const card of places) {
            const key = card.dataset.latitude + ',' + card.dataset.longitude;
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(card);
        }
        for (const group of groups.values()) {
            const links = group.map((card) => card.querySelector('h2 a'));
            const label = links.map((link) => link.textContent).join(', ');
            const point = [Number(group[0].dataset.latitude), Number(group[0].dataset.longitude)];
            const marker = L.marker(point, {
                icon: L.divIcon({
                    className: 'directory-map-pin',
                    html: String(group.length),
                    iconSize: [27, 27],
                    iconAnchor: [13, 13],
                }),
                title: label,
            }).addTo(markers);
            marker.getElement()?.setAttribute('aria-label', label);
            const popup = document.createElement('div');
            popup.className = 'directory-map-popup';
            const address = document.createElement('strong');
            address.textContent = group[0].dataset.address;
            popup.append(address, ...links.map((link) => link.cloneNode(true)));
            marker.bindPopup(popup);
            if (group.some((card) => card.dataset.slug === selected)) marker.openPopup();
        }
        const target = places.find((card) => card.dataset.slug === selected);
        if (target) {
            map.setView([Number(target.dataset.latitude), Number(target.dataset.longitude)], 18, { animate: false });
        } else {
            map.fitBounds(markers.getBounds(), { padding: [28, 28], maxZoom: 17, animate: false });
        }
    };
}
