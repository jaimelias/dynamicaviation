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

	const style = {
		'mapbox.streets': 'streets-v12',
		'mapbox.light': 'light-v11',
		'mapbox.dark': 'dark-v11',
		'mapbox.outdoors': 'outdoors-v12'
	}[mapbox_map_id];

	if(!mapbox_token || typeof style !== 'string')
	{
		return;
	}

	// GL uses a 512px world at zoom zero. The saved zoom uses 256px.
	const map = new mapboxgl.Map({
		container,
		accessToken: mapbox_token,
		style: 'mapbox://styles/mapbox/' + style,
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

	// One shared, high-resolution pin for every airport, independent of the style's sprite.
	const addAirportIcon = () => {
		const canvas = document.createElement('canvas');
		canvas.width = 72;
		canvas.height = 96;
		const context = canvas.getContext('2d');
		context.scale(2, 2);
		const pin = new Path2D('M18 47C15 41 1 28 1 18a17 17 0 1 1 34 0C35 28 21 41 18 47Z');
		context.fillStyle = '#dd3333';
		context.fill(pin);
		context.strokeStyle = '#fff';
		context.stroke(pin);
		context.fillStyle = '#fff';
		context.fill(new Path2D('M18 6Q20 6 20 11V15L29 21V23L20 20V26L23 28V30L18 29L13 30V28L16 26V20L7 23V21L16 15V11Q16 6 18 6Z'));
		map.addImage('aviation-pin', context.getImageData(0, 0, 72, 96), {pixelRatio: 2});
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

		const clusterColor = ['step', ['get', 'point_count'], '#6ecc39', 10, '#f0c20c', 100, '#f18017'];
		map.addLayer({
			id: clusterLayer,
			source: airportLayer,
			type: 'circle',
			filter: ['has', 'point_count'],
			paint: {
				'circle-radius': 15,
				'circle-color': clusterColor,
				'circle-opacity': 0.85,
				'circle-stroke-color': clusterColor,
				'circle-stroke-width': 5,
				'circle-stroke-opacity': 0.45
			}
		});
		map.addLayer({
			id: 'aviation-count',
			source: airportLayer,
			type: 'symbol',
			filter: ['has', 'point_count'],
			layout: {
				'text-field': '{point_count}',
				'text-size': 12,
				'text-allow-overlap': true
			}
		});
		map.addLayer({
			id: airportLayer,
			source: airportLayer,
			type: 'symbol',
			filter: ['!', ['has', 'point_count']],
			layout: {
				'icon-image': 'aviation-pin',
				'icon-anchor': 'bottom',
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

		const popup = new mapboxgl.Popup({offset: [0, -45]});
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
			link.className = 'large';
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
		map.addLayer({
			id: routeLayer,
			type: 'line',
			source: routeLayer,
			layout: {'line-cap': 'round', 'line-join': 'round'},
			paint: {'line-color': '#ff6d33', 'line-width': 5}
		}, clusterLayer);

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
