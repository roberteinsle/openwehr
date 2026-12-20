// Wasserkarte: all Löschwasserquellen as coloured dots (green available, red defective, grey
// locked; an amber ring when the Prüfung is due), the Einsatzstelle with its nearest sources highlighted, "Mein Standort" by GPS, and a
// picker to set a source's position. Leaflet with OpenStreetMap tiles – no API key in the browser.
// The dots are drawn on one canvas, not as DOM elements, so a Landkreis with tens of thousands of
// sources stays smooth. The Wasserkarte itself loads compact markers [id, lat, lng, status, due]
// from the component (remote) and asks a popup's text when it is tapped; other pages (Einsatzbericht,
// Objektpläne) still pass a few full markers {id, lat, lng, color, due, title, info, url} inline.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const tiles = () => L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
});

const dot = (color, big = false, due = false) => L.divIcon({
    className: '',
    html: `<span style="display:block;width:${big ? 26 : 18}px;height:${big ? 26 : 18}px;border-radius:9999px;background:${color};border:${big ? 4 : 3}px solid ${big ? '#1B2645' : (due ? '#f59e0b' : '#fff')};box-shadow:0 1px 4px rgba(0,0,0,.5)"></span>`,
    iconSize: big ? [26, 26] : [18, 18],
    iconAnchor: big ? [13, 13] : [9, 9],
});

const fire = () => L.divIcon({
    className: '',
    html: '<span style="display:block;width:30px;height:30px;border-radius:9999px;background:#ED2F12;border:4px solid #fff;box-shadow:0 0 0 3px #ED2F12"></span>',
    iconSize: [30, 30],
    iconAnchor: [15, 15],
});

// Text goes in via textContent so data can't inject markup
const popup = (m) => {
    const box = document.createElement('div');
    const title = document.createElement('strong');
    title.textContent = m.title;
    const info = document.createElement('div');
    info.textContent = m.info;
    const link = document.createElement('a');
    link.href = m.url;
    link.textContent = 'Details';
    box.append(title, info, link);
    return box;
};

// A compact marker from the Wasserkarte becomes the same shape as a full one
const normalize = (m, colors) => (Array.isArray(m)
    ? { id: m[0], lat: m[1], lng: m[2], color: colors[m[3]] ?? '#6b7280', due: m[4] === 1 }
    : m);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('waterMap', ({ markers = [], center, einsatz, highlight = [], remote = false, colors = {} }) => ({
        map: null,
        layer: null,
        renderer: null,
        me: null,
        locating: false,
        loading: remote,
        loadingOsm: false,
        async init() {
            this.map = L.map(this.$refs.map, { scrollWheelZoom: false, preferCanvas: true });
            this.renderer = L.canvas({ padding: 0.5 });
            tiles().addTo(this.map);
            this.layer = L.layerGroup().addTo(this.map);
            if (einsatz) {
                L.marker([einsatz.lat, einsatz.lng], { icon: fire(), zIndexOffset: 1000 }).bindPopup('Einsatzstelle').addTo(this.map);
                this.map.setView([einsatz.lat, einsatz.lng], 16);
            } else if (!remote && markers.length) {
                this.fit(markers);
            } else {
                this.map.setView(center ?? [51.16, 10.45], center ? 14 : 6);
            }
            // Live: Livewire sends the markers again when the status changes
            window.addEventListener('water-markers', (e) => this.draw(e.detail.markers, e.detail.highlight ?? highlight));
            if (!remote) {
                this.draw(markers, highlight);
                return;
            }
            try {
                const data = await this.$wire.mapData();
                this.draw(data.markers, data.highlight);
                if (!einsatz && data.markers.length) {
                    this.fit(data.markers);
                }
            } finally {
                this.loading = false;
            }
        },
        // Bounds from the coordinates directly: no throwaway marker per source
        fit(list) {
            let s = 90, w = 180, n = -90, e = -180;
            list.forEach((raw) => {
                const m = normalize(raw, colors);
                s = Math.min(s, m.lat);
                n = Math.max(n, m.lat);
                w = Math.min(w, m.lng);
                e = Math.max(e, m.lng);
            });
            this.map.fitBounds(L.latLngBounds([s, w], [n, e]).pad(0.1), { maxZoom: 16 });
        },
        draw(list, ids = []) {
            this.layer.clearLayers();
            const all = list.map((m) => normalize(m, colors));
            // Highlighted ones last, so they lie on top
            const big = all.filter((m) => ids.includes(m.id));
            all.filter((m) => !ids.includes(m.id)).concat(big).forEach((m) => {
                const isBig = ids.includes(m.id);
                const dotMarker = L.circleMarker([m.lat, m.lng], {
                    renderer: this.renderer,
                    radius: isBig ? 11 : 7,
                    fillColor: m.color,
                    fillOpacity: 1,
                    color: isBig ? '#1B2645' : (m.due ? '#f59e0b' : '#fff'),
                    weight: isBig ? 4 : 3,
                });
                dotMarker.on('click', () => this.open(m));
                dotMarker.addTo(this.layer);
            });
        },
        // One popup for all dots. Full markers carry their text; the Wasserkarte asks for it when a dot is tapped
        async open(m) {
            const box = L.popup({ offset: [0, -4] }).setLatLng([m.lat, m.lng]).setContent(m.title ? popup(m) : 'Lade …').openOn(this.map);
            if (!m.title) {
                const info = await this.$wire.sourceInfo(m.id);
                box.setContent(info ? popup(info) : 'Nicht mehr vorhanden');
            }
        },
        // Hydrantenwart: take over what OpenStreetMap has in the visible section (preview first)
        async osmPreview() {
            const b = this.map.getBounds();
            this.loadingOsm = true;
            try {
                await this.$wire.osmPreview(b.getSouth(), b.getWest(), b.getNorth(), b.getEast());
            } finally {
                this.loadingOsm = false;
            }
        },
        locate() {
            if (!navigator.geolocation) {
                return;
            }
            this.locating = true;
            navigator.geolocation.getCurrentPosition((pos) => {
                this.locating = false;
                const point = [pos.coords.latitude, pos.coords.longitude];
                this.me ??= L.circleMarker(point, { radius: 8, color: '#2563eb', fillOpacity: 0.8 }).addTo(this.map);
                this.me.setLatLng(point);
                this.map.setView(point, 16);
                this.$wire.nearPoint(point[0], point[1]);
            }, () => (this.locating = false), { enableHighAccuracy: true, timeout: 10000 });
        },
    }));

    // Setting a source's position: tap the map, drag the dot or take the phone's GPS
    window.Alpine.data('waterPicker', ({ lat, lng }) => ({
        map: null,
        marker: null,
        init() {
            const has = lat !== null && lng !== null;
            this.map = L.map(this.$refs.map, { scrollWheelZoom: false }).setView(has ? [lat, lng] : [51.16, 10.45], has ? 17 : 6);
            tiles().addTo(this.map);
            if (has) {
                this.place([lat, lng]);
            }
            this.map.on('click', (e) => this.set(e.latlng.lat, e.latlng.lng));
        },
        place(point) {
            if (this.marker) {
                this.marker.setLatLng(point);
                return;
            }
            this.marker = L.marker(point, { icon: dot('#1B2645', true), draggable: true }).addTo(this.map);
            this.marker.on('dragend', () => this.set(this.marker.getLatLng().lat, this.marker.getLatLng().lng));
        },
        set(la, ln) {
            this.place([la, ln]);
            this.$wire.$set('form.latitude', la.toFixed(7));
            this.$wire.$set('form.longitude', ln.toFixed(7));
        },
        gps() {
            navigator.geolocation?.getCurrentPosition((pos) => {
                this.set(pos.coords.latitude, pos.coords.longitude);
                this.map.setView([pos.coords.latitude, pos.coords.longitude], 18);
            }, () => {}, { enableHighAccuracy: true, timeout: 10000 });
        },
    }));
});
