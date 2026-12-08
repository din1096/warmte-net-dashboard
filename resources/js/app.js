import './bootstrap';

import Alpine from 'alpinejs';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

window.Alpine = Alpine;

// ---- Warmtenet-kaart: stijlen en hulpfuncties ----

const TYPE_LABEL = {
	TERMIS2Node: 'Knooppunt',
	TERMIS2Pipe: 'Leiding',
	TERMIS2Plant: 'Warmtecentrale',
	TERMIS2Heatexchanger: 'Warmtewisselaar',
	TERMIS2ShutoffValve: 'Afsluiter',
};

const POINT_STYLE = {
	TERMIS2Node: { radius: 2.5, color: '#475569', weight: 1, fillColor: '#ffffff', fillOpacity: 1 },
	TERMIS2Heatexchanger: { radius: 7, color: '#ffffff', weight: 2, fillColor: '#7c3aed', fillOpacity: 1 },
	TERMIS2ShutoffValve: { radius: 5, color: '#ffffff', weight: 2, fillColor: '#0f172a', fillOpacity: 1 },
	TERMIS2Plant: { radius: 10, color: '#ffffff', weight: 3, fillColor: '#e9954c', fillOpacity: 1 },
};

/**
 * Meetwaarden die de import opslaat. TERMIS exporteert SI-eenheden
 * (Kelvin, Pascal, Watt, kg/s, m³/s); hier omgerekend naar leesbare eenheden.
 * [label, eenheid, omrekening]
 */
const K = (v) => v - 273.15;      // Kelvin → °C
const BAR = (v) => v / 1e5;       // Pa → bar
const KW = (v) => v / 1000;       // W → kW
const M3H = (v) => v * 3600;      // m³/s → m³/h
const TH = (v) => v * 3.6;        // kg/s → t/h
const SAME = (v) => v;

const ATTRIBUTE_LABEL = {
	TSup: ['Aanvoertemperatuur', '°C', K], TRet: ['Retourtemperatuur', '°C', K],
	TSupUps: ['Aanvoertemp. begin', '°C', K], TSupDws: ['Aanvoertemp. eind', '°C', K],
	TRetUps: ['Retourtemp. begin', '°C', K], TRetDws: ['Retourtemp. eind', '°C', K],
	TUps: ['Temperatuur in', '°C', K], TDws: ['Temperatuur uit', '°C', K], TemperatureRet: ['Retourtemp. klant', '°C', K],
	PSup: ['Druk aanvoer', 'bar', BAR], PRet: ['Druk retour', 'bar', BAR], DPDiff: ['Drukverschil', 'bar', BAR],
	PSupUps: ['Druk aanvoer begin', 'bar', BAR], PSupDws: ['Druk aanvoer eind', 'bar', BAR],
	PRetUps: ['Druk retour begin', 'bar', BAR], PRetDws: ['Druk retour eind', 'bar', BAR],
	Q: ['Massadebiet', 't/h', TH], Qvol: ['Volumedebiet', 'm³/h', M3H],
	QSupUps: ['Massadebiet aanvoer', 't/h', TH], QRetUps: ['Massadebiet retour', 't/h', TH],
	QvolSupUps: ['Volumedebiet aanvoer', 'm³/h', M3H], QvolRetUps: ['Volumedebiet retour', 'm³/h', M3H],
	VSupUps: ['Snelheid aanvoer', 'm/s', SAME], VRetUps: ['Snelheid retour', 'm/s', SAME],
	HeatLossSup: ['Warmteverlies aanvoer', 'W/m', SAME], HeatLossRet: ['Warmteverlies retour', 'W/m', SAME],
	E: ['Vermogen', 'kW', KW], Power: ['Vermogen klant', 'kW', KW], EPump: ['Pompvermogen', 'kW', KW],
	TotCost: ['Totale kosten', '', SAME], ValveOpen: ['Open (1 = ja)', '', SAME],
};

const PROPERTY_LABEL = {
	Materiaal: 'Materiaal', DN_Maat: 'DN-maat', TypeLeidin: 'Soort leiding', Aanlegdatu: 'Aanlegjaar',
	LengthSup: 'Lengte (m)', AanvRet: 'Aanvoer/retour', _Status: 'Status',
	Node_ups_ID: 'Van node', Node_dws_ID: 'Naar node', ConnectionID: 'Op leiding',
};

const fmt = (n, digits = 1) => Number(n).toLocaleString('nl-NL', { maximumFractionDigits: digits });

const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/** Kleur van een leiding op basis van aanvoertemperatuur: blauw (koud) → oranje → rood (heet). */
function tempColor(t) {
	if (t === null || t === undefined) return '#94a3b8';
	const stops = [[40, '#2563eb'], [60, '#06b6d4'], [75, '#f59e0b'], [85, '#ea580c'], [95, '#b91c1c']];
	if (t <= stops[0][0]) return stops[0][1];
	for (const [limit, color] of stops) {
		if (t <= limit) return color;
	}
	return stops[stops.length - 1][1];
}

/** Dikkere lijn voor grotere leidingen (DN-maat in mm). */
function pipeWeight(dn) {
	const d = Number(dn);
	if (!d) return 2.5;
	return Math.min(8, Math.max(2, d / 40));
}

function detailsHtml(o) {
	const rows = [];
	for (const [key, label] of Object.entries(PROPERTY_LABEL)) {
		if (o.properties?.[key]) {
			const value = key === 'LengthSup' ? fmt(o.properties[key]) : o.properties[key];
			rows.push(`<tr><th>${label}</th><td>${escapeHtml(value)}</td></tr>`);
		}
	}
	for (const [attr, value] of Object.entries(o.values ?? {})) {
		const [label, unit, convert] = ATTRIBUTE_LABEL[attr] ?? [attr, '', SAME];
		rows.push(`<tr><th>${label}</th><td>${fmt(convert(value), 2)} ${unit}</td></tr>`);
	}

	const time = o.time ? new Date(o.time.replace(' ', 'T')).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' }) : null;

	return `<div class="network-popup">
		<span class="network-popup-type">${TYPE_LABEL[o.type] ?? escapeHtml(o.type)}</span>
		<strong>${escapeHtml(o.code)}</strong>
		${time ? `<small>Meetwaarden van ${time}</small>` : ''}
		<table>${rows.join('') || '<tr><td>Geen gegevens</td></tr>'}</table>
	</div>`;
}

// De Leaflet-kaart staat bewust NIET in Alpine-state: Alpine zou hem in een Proxy
// verpakken, en dan raken popups/tooltips tijdens het zoomen hun kaart kwijt.
Alpine.data('energyMap', () => {
	let map = null;

	return {
	zoom: 1, // gebruikt door de (verborgen) schematische kaart in dashboard.blade.php

	init() {
		const bounds = [
		[51.7900, 4.6650], // Zuidwest (linksonder)
		[51.8060, 4.6950]  // Noordoost (rechtsboven)
	];
	map = L.map(this.$refs.map, {
		zoomControl: false,
		maxBounds: bounds,
		minZoom: 14, // <-- Pas aan naar jouw minimale zoomniveau
		maxZoom: 19  // <-- Pas aan naar jouw maximale zoomniveau
	}).setView([51.7982559, 4.6795546], 16);
	map.createPane('leerpark');
	map.getPane('leerpark').style.zIndex = '650';

	L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
		maxZoom: 19,	
		attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap-bijdragers</a>',
	}).addTo(map);

	this.$nextTick(() => {
		map.invalidateSize({ animate: false });
		const el = this.$refs.map;
		if (!el || typeof ResizeObserver === 'undefined') return;
		this._ro = new ResizeObserver(() => {
			requestAnimationFrame(() => map?.invalidateSize({ animate: false }));
		});
		this._ro.observe(el);
	});
	this.loadNetwork();
},

	destroy() {
		this._ro?.disconnect();
		map?.remove();
		map = null;
	},


	/** Haal het geïmporteerde warmtenet op en teken leidingen en knooppunten. */
	async loadNetwork() {
		let data;
		try {
			const res = await fetch('/network', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
			data = await res.json();
		} catch (e) {
			console.error('Netwerk laden mislukt', e);
			return;
		}

		if (!data.pipes.length && !data.points.length) {
			// Nog niets geüpload: toon alleen de Leerparkpromenade
			L.circleMarker([51.7982559, 4.6795546], { pane: 'leerpark', ...POINT_STYLE.TERMIS2Plant })
				.addTo(map)
				.bindPopup('<strong>Leerparkpromenade</strong><br>Dordrecht<br><small>Upload netwerkdata om de leidingen te zien.</small>')
				.openPopup();
			return;
		}

		const pipes = L.layerGroup().addTo(map);
		for (const pipe of data.pipes) {
			L.polyline(pipe.coords, {
				pane: 'leerpark',
				color: tempColor(pipe.temp),
				weight: pipeWeight(pipe.dn),
				opacity: 0.9,
				lineCap: 'round',
			})
				.addTo(pipes)
				.bindTooltip(`${escapeHtml(pipe.code)}${pipe.temp !== null ? ` · ${fmt(pipe.temp)} °C` : ''}`, { sticky: true })
				.on('click', (e) => this.showDetails(pipe.id, e.latlng));
		}

		const points = L.layerGroup().addTo(map);
		// Gewone knooppunten eerst, zodat centrale/wisselaars/afsluiters erbovenop liggen
		const order = (p) => (p.type === 'TERMIS2Node' ? 0 : 1);
		for (const p of [...data.points].sort((a, b) => order(a) - order(b))) {
			L.circleMarker([p.lat, p.lng], { pane: 'leerpark', ...(POINT_STYLE[p.type] ?? POINT_STYLE.TERMIS2Node) })
				.addTo(points)
				.bindTooltip(`${TYPE_LABEL[p.type] ?? escapeHtml(p.type)} ${escapeHtml(p.code)}`)
				.on('click', (e) => this.showDetails(p.id, e.latlng));
		}

		this.addLegend(data.time);

		const bounds = L.featureGroup([...pipes.getLayers(), ...points.getLayers()]).getBounds();
		if (bounds.isValid()) {
			map.fitBounds(bounds, { padding: [30, 30] });
		}
	},

	addLegend(time) {
		const legend = L.control({ position: 'bottomleft' });
		legend.onAdd = () => {
			const div = L.DomUtil.create('div', 'network-legend');
			const when = time ? new Date(time.replace(' ', 'T')).toLocaleString('nl-NL', { dateStyle: 'short', timeStyle: 'short' }) : '';
			div.innerHTML = `<strong>Aanvoertemperatuur${when ? ` · ${when}` : ''}</strong>`
				+ [['≤ 40 °C', 40], ['60 °C', 60], ['75 °C', 75], ['85 °C', 85], ['≥ 95 °C', 96]]
					.map(([label, t]) => `<div><i style="background:${tempColor(t)}"></i>${label}</div>`).join('')
				+ `<div><i style="background:${tempColor(null)}"></i>geen meting</div>`
				+ ['TERMIS2Plant', 'TERMIS2Heatexchanger', 'TERMIS2ShutoffValve']
					.map((t) => `<div><i class="dot" style="background:${POINT_STYLE[t].fillColor}"></i>${TYPE_LABEL[t]}</div>`).join('');
			return div;
		};
		legend.addTo(map);
	},

	/** Popup met eigenschappen en de laatste meetwaarden van één object. */
	async showDetails(id, latlng) {
		const popup = L.popup({ maxWidth: 320, maxHeight: 340, autoPanPadding: [20, 20] }).setLatLng(latlng).setContent('Laden…').openOn(map);
		try {
			const res = await fetch(`/network/objects/${id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
			popup.setContent(detailsHtml(await res.json()));
		} catch {
			popup.setContent('Gegevens laden mislukt.');
		}
	},

	zoomIn() {
		map?.zoomIn();
	},

	zoomOut() {
		map?.zoomOut();
	},
};
});


Alpine.data('dashboardSplit', () => ({
    sidebar: 320,
    dragging: false,
    startX: 0,
    startSidebar: 0,
    gutterWidth: 0,
    pointerId: null,

    start(event) {
        if (event.button !== 0) return;

        event.preventDefault();

        const gutterRect = event.currentTarget.getBoundingClientRect();
        this.pointerId = event.pointerId;
        this.startX = event.clientX;
        this.startSidebar = this.sidebar;
        this.gutterWidth = gutterRect.width;
        this.dragging = false;
        event.currentTarget.setPointerCapture(event.pointerId);
    },

    move(event) {
        if (this.pointerId === null || event.pointerId !== this.pointerId) return;

        const difference = event.clientX - this.startX;
        if (!this.dragging && Math.abs(difference) < 4) return;

        this.dragging = true;
        const rect = this.$el.getBoundingClientRect();
        this.sidebar = Math.max(0, Math.min(
            rect.width - this.gutterWidth,
            this.startSidebar + difference
        ));
    },

    stop(event) {
        if (event.pointerId !== this.pointerId) return;

        this.dragging = false;
        this.pointerId = null;
    },
}));

Alpine.start();
