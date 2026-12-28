(() => {
	const container = document.getElementById('aviation_map');

	if(!container || !window.mapboxgl?.supported())
	{
		return;
	}

	const {
		mapbox_base_lat,
		mapbox_base_lon,
		mapbox_map_zoom,
		mapbox_token,
		mapbox_map_id,
		home_url
	} = mapbox_vars();

	// Cluster colors follow the 2–9, 10–99 and 100+ count ranges.
	const {style, basemap, disc, clusters, ink, rim, dashes, outline} = {
		'mapbox.streets': {
			style: 'streets-v12',
			disc: '#114B6C', clusters: ['#147289', '#125770', '#0C3955'],
			ink: '#FFFFFF', rim: '#F5FDFF', dashes: '#BE3D15', outline: '#FFF9F1'
		},
		'mapbox.light': {
			style: 'light-v11',
			disc: '#383A7C', clusters: ['#61639C', '#494A88', '#292C60'],
			ink: '#FDFCFF', rim: '#F3F3FF', dashes: '#B02458', outline: '#FFF5F8'
		},
		'mapbox.dark': {
			style: 'dark-v11',
			disc: '#61E1C0', clusters: ['#4FB3A5', '#69D3BC', '#AFEFDA'],
			ink: '#092420', rim: '#081E20', dashes: '#FFB450', outline: '#2D1A0B'
		},
		'mapbox.outdoors': {
			style: 'outdoors-v12',
			disc: '#124D34', clusters: ['#35744D', '#215F40', '#103D2E'],
			ink: '#F6FFF5', rim: '#F7FFEA', dashes: '#9B2044', outline: '#FFF6ED'
		},
		'mapbox.standard-faded': {
			style: 'standard', basemap: {theme: 'faded'},
			disc: '#375861', clusters: ['#476C71', '#3C5A61', '#26434D'],
			ink: '#FFFDFA', rim: '#F5F2E7', dashes: '#A4482F', outline: '#FFF4E6'
		},
		'mapbox.standard-monochrome': {
			style: 'standard', basemap: {theme: 'monochrome'},
			disc: '#272D37', clusters: ['#5E6571', '#424955', '#242932'],
			ink: '#FCFDFE', rim: '#F1F3F6', dashes: '#224FC7', outline: '#F6F9FF'
		},
		'mapbox.standard-night': {
			style: 'standard', basemap: {lightPreset: 'night'},
			disc: '#C6B4FF', clusters: ['#B6A8FF', '#CDBEFF', '#E6D8FF'],
			ink: '#211538', rim: '#130D2B', dashes: '#59F0E1', outline: '#062D38'
		},
		'mapbox.standard-satellite': {
			style: 'standard-satellite',
			disc: '#FFD364', clusters: ['#F1B041', '#FFC854', '#FFE69B'],
			ink: '#271D09', rim: '#180F08', dashes: '#69F3FF', outline: '#042739'
		},
		'mapbox.satellite-streets': {
			style: 'satellite-streets-v12',
			disc: '#A1DEFF', clusters: ['#7CC5FB', '#A0DEFE', '#C8F0FF'],
			ink: '#0A243B', rim: '#031825', dashes: '#FFA27C', outline: '#210F18'
		}
	}[mapbox_map_id] ?? {};

	if(!mapbox_token || typeof style !== 'string')
	{
		return;
	}

	container.style.setProperty('--map-surface', rim);
	container.style.setProperty('--map-ink', disc);
	container.style.setProperty('--map-accent', dashes);

	// Keep cluster and route colors independent of Standard's lighting.
	const isStandard = style.startsWith('standard');

	// GL uses a 512px world at zoom zero. The saved zoom uses 256px.
	const map = new mapboxgl.Map({
		container,
		accessToken: mapbox_token,
		style: 'mapbox://styles/mapbox/' + style,
		...(basemap && {config: {basemap: {show3dObjects: false, ...basemap}}}),
		projection: 'mercator',
		center: [mapbox_base_lon, mapbox_base_lat],
		zoom: mapbox_map_zoom - 1,
		minZoom: 3,
		maxZoom: 15,
		maxPitch: 0,
		dragRotate: false,
		touchPitch: false,
		touchZoomRotate: false,
		doubleClickZoom: false,
		scrollZoom: false
	});

	map.keyboard.disableRotation();
	map.addControl(new mapboxgl.NavigationControl({showCompass: false}), 'bottom-right');

	// The adjacent form can change height without a window resize.
	const resize = new ResizeObserver(() => map.resize());
	resize.observe(container);
	map.once('remove', () => resize.disconnect());

	const empty = {type: 'FeatureCollection', features: []};
	const airportLayer = 'aviation-airports';
	const clusterLayer = 'aviation-clusters';
	const routeLayer = 'aviation-route';

	const validCoordinates = (lng, lat) => (
		Number.isFinite(lng) && Math.abs(lng) <= 180 &&
		Number.isFinite(lat) && Math.abs(lat) <= 90
	);

	// Keep a dateline crossing in the same view, including on a repeated world.
	const nearestLongitude = (lng, reference) => lng + 360 * Math.round((reference - lng) / 360);

	// Draw the 30px disc and its shadow once at double resolution for all airports.
	const addAirportIcon = () => {
		const canvas = document.createElement('canvas');
		canvas.width = 72;
		canvas.height = 72;
		const context = canvas.getContext('2d');
		context.scale(2, 2);
		context.translate(18, 18);
		context.arc(0, 0, 14, 0, 2 * Math.PI);
		context.shadowColor = '#07232e50';
		context.shadowBlur = 3;
		context.shadowOffsetY = 3;
		context.fillStyle = disc;
		context.fill();
		context.shadowColor = 'transparent';
		context.strokeStyle = rim;
		context.lineWidth = 2;
		context.stroke();

		context.rotate(37 * Math.PI / 180);
		context.scale(0.8, 0.8);
		context.translate(-18, -18);
		context.fillStyle = ink;
		context.fill(new Path2D('M18 6Q20 6 20 11V15L29 21V23L20 20V26L23 28V30L18 29L13 30V28L16 26V20L7 23V21L16 15V11Q16 6 18 6Z'));
		map.addImage('aviation-disc', context.getImageData(0, 0, canvas.width, canvas.height), {pixelRatio: 2});
	};

	const addAirports = () => {
		addAirportIcon();
		map.addSource(airportLayer, {
			type: 'geojson',
			data: empty,
			cluster: true,
			clusterMaxZoom: 14,
			clusterRadius: 80
		});

		const count = ['get', 'point_count'];
		map.addLayer({
			id: clusterLayer,
			source: airportLayer,
			type: 'circle',
			filter: ['has', 'point_count'],
			paint: {
				...(isStandard && {'circle-emissive-strength': 1}),
				'circle-radius': ['step', count, 16, 10, 18, 100, 21],
				'circle-color': ['step', count, clusters[0], 10, clusters[1], 100, clusters[2]],
				'circle-stroke-color': rim,
				'circle-stroke-width': 2
			}
		});
		map.addLayer({
			id: 'aviation-count',
			source: airportLayer,
			type: 'symbol',
			filter: ['has', 'point_count'],
			layout: {
				'text-field': '{point_count}',
				'text-font': ['Open Sans Semibold'],
				'text-size': 13,
				'text-allow-overlap': true
			},
			paint: {'text-color': ink}
		});
		map.addLayer({
			id: airportLayer,
			source: airportLayer,
			type: 'symbol',
			filter: ['!', ['has', 'point_count']],
			layout: {
				'icon-image': 'aviation-disc',
				'icon-anchor': 'center',
				'icon-allow-overlap': true
			}
		});

		const airports = map.getSource(airportLayer);
		const {lang} = dyCoreArgs;
		let searchSequence = 0;
		let previousCenter = '';

		const search = viaIP => {
			const {lat, lng} = map.getCenter().wrap();
			const center = lat + ',' + lng;
			if(!viaIP && center === previousCenter)
			{
				return;
			}

			previousCenter = viaIP ? '' : center;
			const sequence = ++searchSequence;
			algoliaIndex.search({
				hitsPerPage: 1000,
				minimumAroundRadius: 20000,
				attributesToRetrieve: ['_geoloc', 'city', 'airport', 'airport_names', 'iata'],
				attributesToHighlight: [],
				...(viaIP ? {aroundLatLngViaIP: true} : {aroundLatLng: center})
			}, (err, content) => {
				if(sequence !== searchSequence)
				{
					return;
				}
				if(err || !content?.hits)
				{
					previousCenter = '';
					return;
				}

				const features = [];
				for(const {_geoloc, airport, city, airport_names, iata} of content.hits)
				{
					if(!airport || !_geoloc || !validCoordinates(_geoloc.lng, _geoloc.lat))
					{
						continue;
					}

					const name = airport_names?.[lang] || (city && city !== airport ? city + ' - ' + airport : airport);
					features.push({
						type: 'Feature',
						geometry: {type: 'Point', coordinates: [_geoloc.lng, _geoloc.lat]},
						properties: {airport, title: iata ? name + ' (' + iata + ')' : name}
					});
				}
				airports.setData({type: 'FeatureCollection', features});
			});
		};

		search(true);
		map.on('moveend', () => search(false));

		const popup = new mapboxgl.Popup({offset: 16});
		const layers = [airportLayer, clusterLayer];
		const canvas = map.getCanvas();

		map.on('mouseenter', layers, event => {
			canvas.style.cursor = 'pointer';
			canvas.title = event.features[0].properties.title || '';
		});
		map.on('mouseleave', layers, () => {
			canvas.style.cursor = '';
			canvas.title = '';
		});
		map.on('click', layers, event => {
			const {geometry, properties} = event.features[0];
			const center = geometry.coordinates.slice();
			center[0] = nearestLongitude(center[0], event.lngLat.lng);

			if(properties.cluster)
			{
				const sequence = searchSequence;
				airports.getClusterExpansionZoom(properties.cluster_id, (err, zoom) => {
					if(!err && sequence === searchSequence && !map.isMoving())
					{
						map.easeTo({center, zoom, duration: 250});
					}
				});
				return;
			}

			const slug = properties.airport.toLowerCase()
				.normalize('NFD')
				.replace(/[\u0300-\u036f]/g, '')
				.replace(/[^a-z0-9\s-]/g, '')
				.trim()
				.replace(/\s+/g, '-')
				.replace(/-+/g, '-');

			const link = document.createElement('a');
			link.target = '_top';
			link.href = home_url.replace(/\/?$/, '/') + 'fly/' + slug;
			link.textContent = properties.title;
			popup.setLngLat(center).setDOMContent(link).addTo(map);
		});
	};

	// Match the short pan/zoom used for nearby targets and the immediate reset for large moves.
	const moveCamera = (center, zoom) => {
		const delta = zoom - map.getZoom();
		const scale = delta === 0 ? 1 : Math.abs(1 - 2 ** -delta);
		const {x, y} = map.project(center);
		const {clientWidth: width, clientHeight: height} = container;

		if(
			Math.abs(delta) > 4 ||
			Math.abs(x - width / 2) > width * scale ||
			Math.abs(y - height / 2) > height * scale
		)
		{
			map.jumpTo({center, zoom});
			return;
		}
		map.easeTo({center, zoom, duration: 250});
	};

	const addRoute = form => {
		map.addSource(routeLayer, {type: 'geojson', data: empty});
		const addDashes = (id, width, color) => {
			// Mapbox measures dashes in line widths. Keep both strokes aligned at 7px.
			const dash = 7 / width;
			map.addLayer({
				id,
				type: 'line',
				source: routeLayer,
				layout: {'line-cap': 'round', 'line-join': 'round'},
				paint: {
					...(isStandard && {'line-emissive-strength': 1}),
					'line-color': color,
					'line-width': width,
					'line-dasharray': [dash, dash]
				}
			}, clusterLayer);
		};
		addDashes('aviation-route-outline', 5, outline);
		addDashes(routeLayer, 3, dashes);

		const route = map.getSource(routeLayer);
		let hasRoute = false;

		const clear = () => {
			map.stop();
			if(hasRoute)
			{
				route.setData(empty);
				hasRoute = false;
			}
		};

		const showSelection = () => {
			const selected = form.querySelectorAll('.aircraft_selected');
			if(!selected.length)
			{
				return;
			}

			const points = Array.from(selected, field => ({
				x: Number(field.dataset.lon),
				y: Number(field.dataset.lat)
			}));

			if(!points.every(({x, y}) => validCoordinates(x, y)))
			{
				clear();
				return;
			}

			const [start, end] = points;
			let longitude = nearestLongitude(start.x, map.getCenter().lng);

			if(!end || (start.x === end.x && start.y === end.y))
			{
				clear();
				moveCamera([longitude, start.y], 12);
				return;
			}

			let line;
			try
			{
				line = new arc.GreatCircle(start, end).Arc(100, {offset: 10});
			}
			catch
			{
				// Antipodal points have no unique great-circle route.
				clear();
				return;
			}

			const bounds = new mapboxgl.LngLatBounds();
			for(const part of line.geometries)
			{
				for(const [lng, lat] of part.coords)
				{
					longitude = nearestLongitude(lng, longitude);
					bounds.extend([longitude, lat]);
				}
			}

			route.setData(line.json());
			hasRoute = true;
			const camera = map.cameraForBounds(bounds, {padding: 20});
			if(camera)
			{
				moveCamera(camera.center, Math.floor(camera.zoom));
			}
		};

		jQuery(form)
			.on('aviation:airportselected', showSelection)
			.on('aviation:airportcleared', clear);

		// Autocomplete can finish before the map style has loaded.
		showSelection();
	};

	map.once('load', () => {
		if(typeof algoliaIndex === 'undefined')
		{
			return;
		}

		addAirports();

		const form = document.querySelector('.aviation_search_form_container #aircraft_search_form');
		const isMobile = /Android|webOS|iPhone|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
		if(form && !isMobile)
		{
			addRoute(form);
		}
	});
})();
