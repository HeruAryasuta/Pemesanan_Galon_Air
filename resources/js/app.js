import './bootstrap';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

const createAddressMarker = (map, point) => L.marker(point, {
    draggable: true,
    icon: L.divIcon({
        className: 'address-map-marker',
        html: '<svg viewBox="0 0 32 40" aria-hidden="true"><path d="M16 1C7.72 1 1 7.72 1 16c0 10.55 15 23 15 23s15-12.45 15-23C31 7.72 24.28 1 16 1Z"/><circle cx="16" cy="15.5" r="5.25"/></svg>',
        iconSize: [32, 40],
        iconAnchor: [16, 39],
    }),
}).addTo(map);

const isWithinServiceRadius = (latitude, longitude, picker) => {
    const depotLatitude = Number.parseFloat(picker?.dataset.depotLatitude);
    const depotLongitude = Number.parseFloat(picker?.dataset.depotLongitude);
    const radiusKm = Number.parseFloat(picker?.dataset.serviceRadiusKm);

    if (![latitude, longitude, depotLatitude, depotLongitude, radiusKm].every(Number.isFinite)) {
        return null;
    }

    const radians = (degrees) => degrees * Math.PI / 180;
    const latitudeDelta = radians(latitude - depotLatitude);
    const longitudeDelta = radians(longitude - depotLongitude);
    const haversine = Math.sin(latitudeDelta / 2) ** 2
        + Math.cos(radians(depotLatitude))
        * Math.cos(radians(latitude))
        * Math.sin(longitudeDelta / 2) ** 2;
    const distanceKm = 2 * 6371.0088 * Math.asin(Math.min(1, Math.sqrt(haversine)));

    return distanceKm <= radiusKm;
};

const serviceAreaMessage = (picker) => (
    `Alamat berada di luar jangkauan layanan. Batas maksimum ${picker.dataset.serviceRadiusKm} km garis lurus dari depo.`
);

document.querySelectorAll('[data-notification-count-url]').forEach((link) => {
    const badge = link.querySelector('[data-unread-notifications-badge]');
    let requestInProgress = false;

    if (!badge) {
        return;
    }

    const refreshNotificationCount = async () => {
        if (requestInProgress || document.visibilityState === 'hidden') {
            return;
        }

        requestInProgress = true;

        try {
            const response = await fetch(link.dataset.notificationCountUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const result = await response.json();

            if (!response.ok || !Number.isInteger(result.count) || result.count < 0) {
                throw new Error(result.message || 'Respons jumlah notifikasi tidak valid.');
            }

            badge.textContent = result.count > 99 ? '99+' : String(result.count);
            badge.hidden = result.count === 0;
            badge.classList.toggle('hidden', result.count === 0);
            badge.setAttribute('aria-label', `Ada ${result.count} notifikasi baru`);
        } catch (error) {
            console.warn('Unable to refresh the unread notification count.', error);
        } finally {
            requestInProgress = false;
        }
    };

    window.setInterval(refreshNotificationCount, 15000);
    window.addEventListener('focus', refreshNotificationCount);
    document.addEventListener('visibilitychange', refreshNotificationCount);
});

const liveStockBadges = [...document.querySelectorAll('[data-live-stock]')];

if (liveStockBadges.length > 0) {
    const stockLiveUrl = liveStockBadges[0].dataset.stockLiveUrl;
    const stockStatusMessages = [...document.querySelectorAll('[data-stock-live-status]')];
    let stockRequestInProgress = false;

    const updateStockAvailability = (card, stock, minimum, unit, maximumOrderQuantity) => {
        const quantityInput = card.querySelector('[data-stock-quantity]');
        const quickAddQuantity = card.querySelector('[data-stock-add-quantity]');
        const deliveryHoliday = card.dataset.deliveryHoliday === 'true';
        const formattedStock = new Intl.NumberFormat('id-ID').format(stock);

        card.dataset.stockMinimum = String(minimum);

        card.querySelectorAll('[data-live-stock]').forEach((badge) => {
            const label = `Stok: ${formattedStock} ${unit}`;

            badge.dataset.stockUnit = unit;
            if (badge.textContent.trim() !== label) {
                badge.textContent = label;
                badge.setAttribute('aria-label', label);
            }
        });

        card.querySelectorAll('[data-stock-availability]').forEach((availability) => {
            const label = `Stok tersedia: ${formattedStock} ${unit}.`;

            if (availability.textContent !== label) {
                availability.textContent = label;
            }
        });

        card.querySelectorAll('[data-stock-min-label]').forEach((label) => {
            label.textContent = quantityInput
                ? `Minimal pemesanan: ${minimum} ${unit}`
                : `Minimal ${minimum} ${unit}`;
        });

        card.querySelectorAll('[data-stock-indicator]').forEach((indicator) => {
            indicator.classList.remove('bg-rose-500', 'bg-emerald-500', 'bg-[#12377f]');
            indicator.classList.add(stock < 1 ? 'bg-rose-500' : (indicator.dataset.stockIndicator === 'badge' ? 'bg-[#12377f]' : 'bg-emerald-500'));
        });

        if (quantityInput) {
            quantityInput.dataset.currentStock = String(stock);
            quantityInput.dataset.currentMinOrder = String(minimum);
            quantityInput.min = String(minimum);
            quantityInput.max = String(Math.max(minimum, stock));
            quantityInput.disabled = stock < minimum || deliveryHoliday;
        }

        if (quickAddQuantity) {
            quickAddQuantity.value = String(minimum);
        }

        card.querySelectorAll('[data-stock-add-button]').forEach((button) => {
            const requestedQuantity = quantityInput ? Number(quantityInput.value) : Number(quickAddQuantity?.value ?? minimum);
            button.disabled = stock < minimum || deliveryHoliday || requestedQuantity < minimum || requestedQuantity > stock;

            const label = button.querySelector('[data-stock-button-label]');
            if (label) {
                label.textContent = deliveryHoliday
                    ? 'Pengiriman Sedang Libur'
                    : (stock < minimum ? 'Stok kurang dari minimum' : 'Tambah ke Keranjang');
            }
        });
    };

    const refreshLiveStock = async () => {
        if (stockRequestInProgress || document.visibilityState === 'hidden') {
            return;
        }

        stockRequestInProgress = true;

        try {
            const response = await fetch(stockLiveUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                cache: 'no-store',
            });

            if (!response.ok) {
                throw new Error(`Stock request failed with status ${response.status}.`);
            }

            const result = await response.json();

            if (!Array.isArray(result.products)) {
                throw new Error('Stock response did not contain a products list.');
            }

            const currentStockById = new Map(result.products.map((product) => {
                if (
                    !Number.isInteger(product.id)
                    || !Number.isInteger(product.stock)
                    || product.stock < 0
                    || !Number.isInteger(product.min_order)
                    || product.min_order < 1
                    || (product.max_order_quantity !== null && (!Number.isInteger(product.max_order_quantity) || product.max_order_quantity < 1))
                    || typeof product.unit !== 'string'
                ) {
                    throw new Error('Stock response contained invalid product data.');
                }

                return [String(product.id), product];
            }));

            document.querySelectorAll('[data-stock-product-card]').forEach((card) => {
                const product = currentStockById.get(card.dataset.stockProductId);
                const unit = product?.unit || card.querySelector('[data-live-stock]')?.dataset.stockUnit || '';
                const minimum = product?.min_order ?? Number(card.dataset.stockMinimum);

                updateStockAvailability(card, product?.stock ?? 0, minimum, unit, product ? product.max_order_quantity : 100);
            });

            stockStatusMessages.forEach((message) => {
                if (message.textContent !== 'Stok diperbarui otomatis.') {
                    message.textContent = 'Stok diperbarui otomatis.';
                }
            });
        } catch (error) {
            console.warn('Unable to refresh live product stock.', error);
            stockStatusMessages.forEach((message) => {
                if (message.textContent !== 'Pembaruan stok gagal. Menampilkan data terakhir.') {
                    message.textContent = 'Pembaruan stok gagal. Menampilkan data terakhir.';
                }
            });
        } finally {
            stockRequestInProgress = false;
        }
    };

    document.querySelectorAll('[data-stock-quantity]').forEach((input) => {
        input.addEventListener('input', () => {
            const card = input.closest('[data-stock-product-card]');
            const stock = Number(input.dataset.currentStock);
            const minimum = Number(input.dataset.currentMinOrder);
            const holiday = card.dataset.deliveryHoliday === 'true';

            card.querySelectorAll('[data-stock-add-button]').forEach((button) => {
                button.disabled = stock < minimum || holiday || Number(input.value) < minimum || Number(input.value) > stock;
            });
        });
    });

    refreshLiveStock();
    window.setInterval(refreshLiveStock, 15000);
    window.addEventListener('focus', refreshLiveStock);
    document.addEventListener('visibilitychange', refreshLiveStock);
}

const cartUpdateForms = [...document.querySelectorAll('[data-cart-update]')];

if (cartUpdateForms.length > 0) {
    const quantityInputs = cartUpdateForms.map((form) => form.querySelector('[data-cart-quantity]'));
    const subtotal = document.querySelector('[data-cart-subtotal]');
    const updateQueue = { current: Promise.resolve() };
    const formatCurrency = (amount) => `Rp${new Intl.NumberFormat('id-ID').format(amount)}`;

    const updateCartPreview = () => {
        if (quantityInputs.some((input) => !input.checkValidity())) {
            return;
        }

        let itemCount = 0;
        let cartSubtotal = 0;

        quantityInputs.forEach((input) => {
            const quantity = Number.parseInt(input.value, 10);
            const isGallonPricing = input.dataset.gallonPricing === 'true';
            const wholesaleThreshold = Number.parseInt(input.dataset.wholesaleThreshold, 10);
            const unitPrice = isGallonPricing && quantity >= wholesaleThreshold
                ? Number.parseInt(input.dataset.wholesaleUnitPrice, 10)
                : Number.parseInt(input.dataset.unitPrice, 10);
            const lineTotal = quantity * unitPrice;
            const lineTotalElement = document.getElementById(input.dataset.lineTotal);
            const priceTierElement = document.getElementById(input.dataset.priceTier);

            itemCount += quantity;
            cartSubtotal += lineTotal;
            if (lineTotalElement) {
                lineTotalElement.textContent = formatCurrency(lineTotal);
            }
            if (priceTierElement) {
                priceTierElement.textContent = quantity >= wholesaleThreshold
                    ? 'Harga grosir · hemat 10%'
                    : `Harga eceran untuk 50–99 ${input.dataset.unit}`;
            }
        });

        document.querySelectorAll('[data-cart-item-count]').forEach((element) => {
            element.textContent = String(itemCount);
        });
        const headerLink = document.querySelector('[data-cart-header-link]');
        const headerCount = headerLink?.querySelector('[data-cart-header-count]');
        if (headerCount) {
            headerCount.textContent = String(itemCount);
        }
        headerLink?.setAttribute('aria-label', `Keranjang, ${itemCount} item`);

        if (subtotal) {
            subtotal.textContent = formatCurrency(cartSubtotal);
        }
    };

    const saveCartQuantity = async (form) => {
        const input = form.querySelector('[data-cart-quantity]');
        const status = form.querySelector('[data-cart-update-status]');
        const requestedQuantity = input.value;

        if (!input.checkValidity()) {
            input.reportValidity();
            return;
        }

        if (input.value === input.dataset.savedQuantity) {
            return;
        }

        status.classList.remove('text-rose-700', 'text-emerald-700');
        status.textContent = 'Menyimpan…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
                throw new Error(`Perubahan jumlah belum tersimpan (respons server ${response.status}). Periksa koneksi lalu coba lagi.`);
            }

            const result = await response.json();

            if (!response.ok) {
                input.value = input.dataset.savedQuantity;
                updateCartPreview();
                throw new Error(result.message || Object.values(result.errors || {}).flat()[0] || 'Jumlah produk tidak dapat diperbarui.');
            }

            if (
                !Number.isInteger(result.quantity)
                || !Number.isInteger(result.subtotal)
                || !Number.isInteger(result.cart_count)
                || !Number.isInteger(result.unit_price)
                || !['standard', 'retail', 'wholesale'].includes(result.pricing_tier)
            ) {
                throw new Error('Respons penyimpanan jumlah produk tidak valid.');
            }

            input.dataset.savedQuantity = String(result.quantity);
            status.classList.add('text-emerald-700');
            status.textContent = input.value === requestedQuantity ? 'Tersimpan' : 'Menyimpan perubahan…';
            updateCartPreview();
        } catch (error) {
            status.classList.add('text-rose-700');
            status.textContent = error.message || 'Perubahan jumlah belum tersimpan. Periksa koneksi lalu coba lagi.';
        }
    };

    cartUpdateForms.forEach((form) => {
        const input = form.querySelector('[data-cart-quantity]');

        input.addEventListener('input', () => {
            updateCartPreview();
        });

        input.addEventListener('change', () => {
            updateQueue.current = updateQueue.current.then(() => saveCartQuantity(form));
        });

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            updateQueue.current = updateQueue.current.then(() => saveCartQuantity(form));
        });
    });
}

const initializeAddressMap = (container) => {
    if (container.dataset.mapInitialized === 'true') {
        const map = container._addressMap;
        window.setTimeout(() => map?.invalidateSize(), 0);

        return;
    }

    const details = container.closest('details');

    if (details && !details.open) {
        return;
    }

    const picker = container.closest('[data-address-picker]');
    const latitudeInput = picker?.querySelector('input[name="latitude"]');
    const longitudeInput = picker?.querySelector('input[name="longitude"]');
    const locationButton = picker?.querySelector('[data-use-current-location]');
    const locationStatus = picker?.querySelector('[data-location-status]');
    const addressLookupStatus = picker?.querySelector('[data-address-lookup-status]');
    const reverseGeocodeUrl = picker?.querySelector('[data-reverse-geocode-url]')?.value;
    const addressForm = picker?.closest('form');
    const fullAddressInput = addressForm?.querySelector('[name="full_address"]');
    const labelInput = addressForm?.querySelector('[name="label"]');
    const shouldAutoFillLabel = picker?.dataset.autoLabel === 'true';
    const serviceZoneInput = addressForm?.querySelector('[name="service_zone_id"]');
    const detectedAreaInput = addressForm?.querySelector('[name="detected_area"]');
    const detectedAreaDisplay = addressForm?.querySelector('[data-detected-area]');

    if (
        !latitudeInput
        || !longitudeInput
        || !locationButton
        || !locationStatus
        || !addressLookupStatus
        || !reverseGeocodeUrl
        || !fullAddressInput
    ) {
        return;
    }

    const defaultCenter = [-7.318, 112.768];
    const latitude = Number.parseFloat(latitudeInput.value);
    const longitude = Number.parseFloat(longitudeInput.value);
    const hasCoordinates = Number.isFinite(latitude) && Number.isFinite(longitude);
    const map = L.map(container, {
        scrollWheelZoom: false,
    }).setView(hasCoordinates ? [latitude, longitude] : defaultCenter, hasCoordinates ? 16 : 12);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
    }).addTo(map);

    let marker = hasCoordinates
        ? createAddressMarker(map, [latitude, longitude])
        : null;
    let lookupController;
    let lookupTimeout;
    let lookupSequence = 0;
    let labelWasManuallyEdited = false;

    if (shouldAutoFillLabel) {
        labelInput?.addEventListener('input', () => {
            labelWasManuallyEdited = true;
        });
    }

    const lookupAddress = (point) => {
        lookupController?.abort();
        window.clearTimeout(lookupTimeout);
        const currentSequence = ++lookupSequence;
        addressLookupStatus.classList.remove('text-rose-700', 'text-emerald-700');

        if (isWithinServiceRadius(point.lat, point.lng, picker) === false) {
            addressLookupStatus.classList.add('text-rose-700');
            addressLookupStatus.textContent = serviceAreaMessage(picker);
            if (serviceZoneInput) {
                serviceZoneInput.value = '';
            }
            if (detectedAreaInput) {
                detectedAreaInput.value = '';
            }
            if (detectedAreaDisplay) {
                detectedAreaDisplay.value = 'Wilayah belum terdeteksi';
            }
            if (fullAddressInput.readOnly) {
                fullAddressInput.value = '';
            }
            return;
        }

        if (serviceZoneInput) {
            serviceZoneInput.value = '';
        }
        if (detectedAreaInput) {
            detectedAreaInput.value = '';
        }
        if (detectedAreaDisplay) {
            detectedAreaDisplay.value = 'Mendeteksi kecamatan dan wilayah…';
        }

        addressLookupStatus.textContent = 'Mencari alamat untuk titik ini…';

        lookupTimeout = window.setTimeout(async () => {
            lookupController = new AbortController();

            try {
                const response = await fetch(reverseGeocodeUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({
                        latitude: point.lat,
                        longitude: point.lng,
                    }),
                    signal: lookupController.signal,
                });
                const result = await response.json();

                if (currentSequence !== lookupSequence) {
                    return;
                }

                if (response.status === 429) {
                    throw new Error('Terlalu banyak permintaan pencarian alamat. Tunggu sebentar, lalu coba lagi.');
                }

                if (!response.ok) {
                    throw new Error(result.message || 'Alamat tidak dapat ditemukan.');
                }

                fullAddressInput.value = result.full_address;
                const detectedLabel = (result.label || result.full_address.split(',')[0].trim()).slice(0, 100);
                if (labelInput && shouldAutoFillLabel && !labelWasManuallyEdited && detectedLabel) {
                    labelInput.value = detectedLabel;
                }
                addressLookupStatus.classList.add('text-emerald-700');
                if (serviceZoneInput) {
                    serviceZoneInput.value = result.service_zone_id ? String(result.service_zone_id) : '';
                    if (detectedAreaInput) {
                        detectedAreaInput.value = result.detected_area || '';
                    }
                    if (detectedAreaDisplay) {
                        detectedAreaDisplay.value = result.service_zone_id
                            ? `${result.service_zone_name} - ${result.detected_area || 'Kecamatan belum terdeteksi'}`
                            : 'Wilayah belum terdeteksi dari titik ini';
                    }
                    addressLookupStatus.textContent = result.service_zone_id
                        ? `Alamat dan wilayah ${result.service_zone_name} berhasil diisi otomatis${result.detected_area ? ` untuk Kecamatan ${result.detected_area}` : ''}.`
                        : 'Alamat berhasil diisi otomatis, tetapi wilayah layanan belum dapat dikenali dari titik ini.';
                } else {
                    addressLookupStatus.textContent = 'Alamat berhasil diisi otomatis. Silakan periksa kembali sebelum menyimpan.';
                }
            } catch (error) {
                if (error.name === 'AbortError' || currentSequence !== lookupSequence) {
                    return;
                }

                addressLookupStatus.classList.add('text-rose-700');
                addressLookupStatus.textContent = error.message || 'Alamat tidak dapat ditemukan. Silakan isi secara manual.';
            }
        }, 1100);
    };

    const setCoordinates = (point) => {
        latitudeInput.value = point.lat.toFixed(7);
        longitudeInput.value = point.lng.toFixed(7);
        latitudeInput.dispatchEvent(new Event('change', { bubbles: true }));
        longitudeInput.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const updateCoordinatesFromMarker = () => {
        const point = marker.getLatLng();
        setCoordinates(point);
        lookupAddress(point);
    };

    const placeMarker = (point) => {
        if (marker) {
            marker.setLatLng(point);
        } else {
            marker = createAddressMarker(map, point);
            marker.on('dragend', updateCoordinatesFromMarker);
        }

        setCoordinates(point);
        lookupAddress(point);
    };

    const requestCurrentLocation = () => {
        if (!navigator.geolocation) {
            locationStatus.textContent = 'Browser ini tidak mendukung pengambilan lokasi otomatis.';
            locationStatus.classList.add('text-rose-700');
            return;
        }

        locationButton.disabled = true;
        locationStatus.classList.remove('text-rose-700', 'text-emerald-700');
        locationStatus.textContent = 'Sedang mengambil lokasi perangkat…';

        navigator.geolocation.getCurrentPosition(
            (position) => {
                const point = L.latLng(position.coords.latitude, position.coords.longitude);
                placeMarker(point);
                map.setView(point, 17);
                locationButton.disabled = false;
                locationStatus.classList.remove('text-rose-700');
                locationStatus.classList.add('text-emerald-700');
                locationStatus.textContent = `Lokasi ditemukan (akurasi ±${Math.round(position.coords.accuracy)} m). Periksa marker sebelum menyimpan.`;
            },
            (error) => {
                const messages = {
                    [error.PERMISSION_DENIED]: 'Izin lokasi ditolak. Izinkan akses lokasi di browser, atau pilih titik pada peta.',
                    [error.POSITION_UNAVAILABLE]: 'Lokasi perangkat tidak tersedia. Periksa GPS atau koneksi, lalu coba lagi.',
                    [error.TIMEOUT]: 'Pengambilan lokasi terlalu lama. Coba lagi atau pilih titik pada peta.',
                };

                locationButton.disabled = false;
                locationStatus.classList.remove('text-emerald-700');
                locationStatus.classList.add('text-rose-700');
                locationStatus.textContent = messages[error.code] || 'Lokasi tidak dapat diambil. Pilih titik pada peta secara manual.';
            },
            {
                enableHighAccuracy: true,
                maximumAge: 0,
                timeout: 15000,
            },
        );
    };

    locationButton.addEventListener('click', requestCurrentLocation);

    if (picker.dataset.autoLocate === 'true' && !hasCoordinates) {
        requestCurrentLocation();
    }

    if (marker) {
        marker.on('dragend', updateCoordinatesFromMarker);
    }

    map.on('click', (event) => placeMarker(event.latlng));

    const updateMarkerFromInputs = () => {
        const nextLatitude = Number.parseFloat(latitudeInput.value);
        const nextLongitude = Number.parseFloat(longitudeInput.value);

        if (
            Number.isFinite(nextLatitude)
            && Number.isFinite(nextLongitude)
            && nextLatitude >= -90
            && nextLatitude <= 90
            && nextLongitude >= -180
            && nextLongitude <= 180
        ) {
            const point = L.latLng(nextLatitude, nextLongitude);

            if (marker) {
                marker.setLatLng(point);
            } else {
                marker = createAddressMarker(map, point);
                marker.on('dragend', () => setCoordinates(marker.getLatLng()));
            }

            map.panTo(point);
            lookupAddress(point);
        }
    };

    latitudeInput.addEventListener('change', updateMarkerFromInputs);
    longitudeInput.addEventListener('change', updateMarkerFromInputs);
    container.dataset.mapInitialized = 'true';
    container._addressMap = map;
};

const initializeRouteMap = (container) => {
    let points;
    let geometry;

    try {
        points = JSON.parse(container.dataset.routeMapPoints || '[]');
        geometry = JSON.parse(container.dataset.routeMapGeometry || '[]');
    } catch (error) {
        console.error('Unable to parse OSRM route map data.', error);
        return;
    }

    const hasValidPoints = Array.isArray(points) && points.length > 0 && points.every((point) => (
        Number.isFinite(point.latitude)
        && point.latitude >= -90
        && point.latitude <= 90
        && Number.isFinite(point.longitude)
        && point.longitude >= -180
        && point.longitude <= 180
        && typeof point.label === 'string'
        && /^(D|[1-9]\d*)$/.test(point.label)
    ));

    if (!hasValidPoints) {
        console.error('OSRM route map received invalid waypoint coordinates.');
        return;
    }

    const map = L.map(container, {
        scrollWheelZoom: false,
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
    }).addTo(map);

    points.forEach((point) => {
        const isDepot = point.label === 'D';
        const icon = L.divIcon({
            className: 'route-map-marker',
            html: `<span class="${isDepot ? 'route-map-marker-depot' : 'route-map-marker-stop'}">${point.label}</span>`,
            iconSize: [32, 32],
            iconAnchor: [16, 16],
        });

        L.marker([point.latitude, point.longitude], { icon })
            .bindTooltip(isDepot ? 'Depo' : `Pengantaran ${point.label}`)
            .addTo(map);
    });

    if (Array.isArray(geometry) && geometry.length >= 2) {
        const routeCoordinates = geometry.map(([longitude, latitude]) => [latitude, longitude]);
        const validGeometry = routeCoordinates.every(([latitude, longitude]) => (
            Number.isFinite(latitude)
            && latitude >= -90
            && latitude <= 90
            && Number.isFinite(longitude)
            && longitude >= -180
            && longitude <= 180
        ));

        if (!validGeometry) {
            console.error('OSRM route map received invalid route geometry.');
            map.remove();
            return;
        }

        const routeWaypoints = [...points, points[0]];
        const waypointIndices = [0];
        let previousWaypointIndex = 0;
        let canSplitRoute = points.length >= 2;

        for (let pointIndex = 1; canSplitRoute && pointIndex < routeWaypoints.length; pointIndex += 1) {
            const waypoint = L.latLng(routeWaypoints[pointIndex].latitude, routeWaypoints[pointIndex].longitude);
            const lastPossibleIndex = routeCoordinates.length - (routeWaypoints.length - pointIndex);
            let closestIndex = -1;
            let closestDistance = Number.POSITIVE_INFINITY;

            for (let geometryIndex = previousWaypointIndex + 1; geometryIndex <= lastPossibleIndex; geometryIndex += 1) {
                const distance = map.distance(waypoint, routeCoordinates[geometryIndex]);
                if (distance < closestDistance) {
                    closestIndex = geometryIndex;
                    closestDistance = distance;
                }
            }

            if (closestIndex < 0) {
                canSplitRoute = false;
                break;
            }

            waypointIndices.push(closestIndex);
            previousWaypointIndex = closestIndex;
        }

        const finalStopIndex = waypointIndices[waypointIndices.length - 2];
        const canShowTripDirections = canSplitRoute
            && waypointIndices.length === routeWaypoints.length
            && finalStopIndex > 0
            && finalStopIndex < routeCoordinates.length - 1;
        const outboundCoordinates = canShowTripDirections
            ? routeCoordinates.slice(0, finalStopIndex + 1)
            : routeCoordinates;
        const returnCoordinates = canShowTripDirections
            ? routeCoordinates.slice(finalStopIndex)
            : [];
        const outboundLine = L.polyline(outboundCoordinates, {
            color: '#12377f',
            weight: 6,
            opacity: 0.9,
        }).addTo(map);
        const returnLine = canShowTripDirections
            ? L.polyline(returnCoordinates, {
                color: '#e27836',
                weight: 5,
                opacity: 1,
                dashArray: '8 9',
            }).addTo(map)
            : null;

        const bounds = outboundLine.getBounds();
        returnLine?.getLatLngs().forEach((coordinate) => bounds.extend(coordinate));
        points.forEach((point) => bounds.extend([point.latitude, point.longitude]));
        map.fitBounds(bounds, { padding: [32, 32], maxZoom: 15 });

        const addDirectionArrows = (coordinates, color, offsetDirection, directionLabel) => {
            const projectedCoordinates = coordinates.map((coordinate) => map.latLngToLayerPoint(coordinate));
            const segments = projectedCoordinates.slice(1).map((point, index) => {
                const start = projectedCoordinates[index];
                const deltaX = point.x - start.x;
                const deltaY = point.y - start.y;

                return {
                    start,
                    deltaX,
                    deltaY,
                    length: Math.hypot(deltaX, deltaY),
                };
            }).filter((segment) => segment.length > 0);
            const totalLength = segments.reduce((length, segment) => length + segment.length, 0);

            if (totalLength <= 80) {
                return;
            }

            const arrowFractions = totalLength > 500 ? [0.25, 0.5, 0.75] : [0.5];

            arrowFractions.forEach((fraction) => {
                let remainingDistance = totalLength * fraction;
                const segment = segments.find((item) => {
                    if (remainingDistance <= item.length) {
                        return true;
                    }

                    remainingDistance -= item.length;

                    return false;
                });

                if (!segment) {
                    return;
                }

                const progress = remainingDistance / segment.length;
                const normalLength = Math.hypot(segment.deltaX, segment.deltaY);
                const laneOffset = 7 * offsetDirection;
                const arrowPoint = L.point(
                    segment.start.x + segment.deltaX * progress - (segment.deltaY / normalLength) * laneOffset,
                    segment.start.y + segment.deltaY * progress + (segment.deltaX / normalLength) * laneOffset,
                );
                const angle = Math.atan2(segment.deltaY, segment.deltaX) * 180 / Math.PI;
                const icon = L.divIcon({
                    className: 'route-direction-arrow-icon',
                    html: `<span class="route-direction-arrow" style="--route-direction-color:${color};transform: rotate(${angle}deg)"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2 2.5 14 8 2 13.5 5 8 2 2.5Z"/></svg></span>`,
                    iconSize: [26, 26],
                    iconAnchor: [13, 13],
                });

                L.marker(map.layerPointToLatLng(arrowPoint), { icon })
                    .bindTooltip(`Arah ${directionLabel}`)
                    .addTo(map);
            });
        };

        addDirectionArrows(outboundCoordinates, '#12377f', -1, 'pergi');
        if (canShowTripDirections) {
            addDirectionArrows(returnCoordinates, '#e27836', -1, 'pulang');
        }
    } else {
        map.setView([points[0].latitude, points[0].longitude], 14);
    }
};

const initializeCourierRouteMap = (container) => {
    const depotLatitude = Number.parseFloat(container.dataset.depotLatitude);
    const depotLongitude = Number.parseFloat(container.dataset.depotLongitude);
    const destinationLatitude = Number.parseFloat(container.dataset.destinationLatitude);
    const destinationLongitude = Number.parseFloat(container.dataset.destinationLongitude);
    const routeButton = container.parentElement?.querySelector('[data-courier-route-button]');
    const status = container.parentElement?.querySelector('[data-courier-route-status]');

    if (
        !routeButton
        || !status
        || !container.dataset.routeUrl
        || !Number.isFinite(depotLatitude)
        || !Number.isFinite(depotLongitude)
        || !Number.isFinite(destinationLatitude)
        || !Number.isFinite(destinationLongitude)
        || Math.abs(depotLatitude) > 90
        || Math.abs(depotLongitude) > 180
        || Math.abs(destinationLatitude) > 90
        || Math.abs(destinationLongitude) > 180
    ) {
        console.error('Courier route map is missing valid destination data.');
        return;
    }

    const map = L.map(container, {
        scrollWheelZoom: false,
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
    }).addTo(map);

    const markerLayer = L.layerGroup().addTo(map);
    const routeLayer = L.layerGroup().addTo(map);
    const depot = L.circleMarker([depotLatitude, depotLongitude], {
        color: '#fff',
        fillColor: '#f28d54',
        fillOpacity: 1,
        radius: 9,
        weight: 3,
    }).bindTooltip('Depo').addTo(markerLayer);

    const destination = L.circleMarker([destinationLatitude, destinationLongitude], {
        color: '#fff',
        fillColor: '#e05252',
        fillOpacity: 1,
        radius: 9,
        weight: 3,
    }).bindTooltip('Alamat tujuan').addTo(markerLayer);

    map.fitBounds(L.latLngBounds(depot.getLatLng(), destination.getLatLng()), {
        padding: [32, 32],
        maxZoom: 15,
    });

    routeButton.addEventListener('click', async () => {
        routeButton.disabled = true;
        status.classList.remove('text-rose-700', 'text-emerald-700');
        status.textContent = 'Memuat rute pulang-pergi dari depo melalui semua pemberhentian…';

        try {
            const response = await fetch(container.dataset.routeUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Rute jalan tidak dapat dihitung.');
            }

            if (
                !Array.isArray(result.geometry)
                || result.geometry.length < 2
                || !Number.isFinite(result.distance_meters)
                || !Number.isFinite(result.duration_seconds)
                || !Array.isArray(result.points)
                || result.points.length < 2
            ) {
                throw new Error('Respons rute dari server tidak valid.');
            }

            const validPoints = result.points.every((point) => (
                Number.isFinite(point.latitude)
                && Math.abs(point.latitude) <= 90
                && Number.isFinite(point.longitude)
                && Math.abs(point.longitude) <= 180
                && typeof point.label === 'string'
                && /^(D|[1-9]\d*)$/.test(point.label)
            ));
            if (!validPoints) {
                throw new Error('Titik pemberhentian dari server tidak valid.');
            }

            const coordinates = result.geometry.map(([routeLongitude, routeLatitude]) => [
                routeLatitude,
                routeLongitude,
            ]);
            const validCoordinates = coordinates.every(([routeLatitude, routeLongitude]) => (
                Number.isFinite(routeLatitude)
                && Math.abs(routeLatitude) <= 90
                && Number.isFinite(routeLongitude)
                && Math.abs(routeLongitude) <= 180
            ));
            if (!validCoordinates) {
                throw new Error('Koordinat rute dari server tidak valid.');
            }

            const routeWaypoints = [...result.points, result.points[0]];
            const waypointIndices = [0];
            let previousWaypointIndex = 0;
            let canSplitRoute = result.points.length >= 2;

            for (let pointIndex = 1; canSplitRoute && pointIndex < routeWaypoints.length; pointIndex += 1) {
                const waypoint = L.latLng(routeWaypoints[pointIndex].latitude, routeWaypoints[pointIndex].longitude);
                const lastPossibleIndex = coordinates.length - (routeWaypoints.length - pointIndex);
                let closestIndex = -1;
                let closestDistance = Number.POSITIVE_INFINITY;

                for (let geometryIndex = previousWaypointIndex + 1; geometryIndex <= lastPossibleIndex; geometryIndex += 1) {
                    const distance = map.distance(waypoint, coordinates[geometryIndex]);
                    if (distance < closestDistance) {
                        closestIndex = geometryIndex;
                        closestDistance = distance;
                    }
                }

                if (closestIndex < 0) {
                    canSplitRoute = false;
                    break;
                }

                waypointIndices.push(closestIndex);
                previousWaypointIndex = closestIndex;
            }

            const finalStopIndex = waypointIndices[waypointIndices.length - 2];
            const canShowTripDirections = canSplitRoute
                && waypointIndices.length === routeWaypoints.length
                && finalStopIndex > 0
                && finalStopIndex < coordinates.length - 1;
            const outboundCoordinates = canShowTripDirections
                ? coordinates.slice(0, finalStopIndex + 1)
                : coordinates;
            const returnCoordinates = canShowTripDirections
                ? coordinates.slice(finalStopIndex)
                : [];

            routeLayer.clearLayers();
            markerLayer.clearLayers();
            result.points.forEach((point) => {
                const isDepot = point.label === 'D';
                const icon = L.divIcon({
                    className: 'route-map-marker',
                    html: `<span class="${isDepot ? 'route-map-marker-depot' : 'route-map-marker-stop'}">${point.label}</span>`,
                    iconSize: [32, 32],
                    iconAnchor: [16, 16],
                });
                L.marker([point.latitude, point.longitude], { icon })
                    .bindTooltip(isDepot ? 'Depo' : `Pemberhentian ${point.label}`)
                    .addTo(markerLayer);
            });

            const outboundLine = L.polyline(outboundCoordinates, {
                color: '#12377f',
                weight: 6,
                opacity: 0.9,
            }).addTo(routeLayer);
            const returnLine = canShowTripDirections
                ? L.polyline(returnCoordinates, {
                    color: '#e27836',
                    weight: 5,
                    opacity: 1,
                    dashArray: '8 9',
                }).addTo(routeLayer)
                : null;
            const bounds = outboundLine.getBounds();
            returnLine?.getLatLngs().forEach((coordinate) => bounds.extend(coordinate));
            result.points.forEach((point) => bounds.extend([point.latitude, point.longitude]));
            map.fitBounds(bounds, { padding: [32, 32], maxZoom: 16 });
            const addDirectionArrows = (routeCoordinates, color, directionLabel) => {
                const projectedCoordinates = routeCoordinates.map((coordinate) => map.latLngToLayerPoint(coordinate));
                const segments = projectedCoordinates.slice(1).map((point, index) => {
                    const start = projectedCoordinates[index];
                    const deltaX = point.x - start.x;
                    const deltaY = point.y - start.y;

                    return {
                        start,
                        deltaX,
                        deltaY,
                        length: Math.hypot(deltaX, deltaY),
                    };
                }).filter((segment) => segment.length > 0);
                const totalLength = segments.reduce((length, segment) => length + segment.length, 0);
                if (totalLength <= 80) {
                    return;
                }

                const arrowFractions = totalLength > 500 ? [0.25, 0.5, 0.75] : [0.5];
                arrowFractions.forEach((fraction) => {
                    let remainingDistance = totalLength * fraction;
                    const segment = segments.find((item) => {
                        if (remainingDistance <= item.length) {
                            return true;
                        }

                        remainingDistance -= item.length;

                        return false;
                    });
                    if (!segment) {
                        return;
                    }

                    const progress = remainingDistance / segment.length;
                    const normalLength = Math.hypot(segment.deltaX, segment.deltaY);
                    const laneOffset = -7;
                    const arrowPoint = L.point(
                        segment.start.x + segment.deltaX * progress - (segment.deltaY / normalLength) * laneOffset,
                        segment.start.y + segment.deltaY * progress + (segment.deltaX / normalLength) * laneOffset,
                    );
                    const angle = Math.atan2(segment.deltaY, segment.deltaX) * 180 / Math.PI;
                    const icon = L.divIcon({
                        className: 'route-direction-arrow-icon',
                        html: `<span class="route-direction-arrow" style="--route-direction-color:${color};transform: rotate(${angle}deg)"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2 2.5 14 8 2 13.5 5 8 2 2.5Z"/></svg></span>`,
                        iconSize: [26, 26],
                        iconAnchor: [13, 13],
                    });
                    L.marker(map.layerPointToLatLng(arrowPoint), { icon })
                        .bindTooltip(`Arah ${directionLabel}`)
                        .addTo(routeLayer);
                });
            };

            addDirectionArrows(outboundCoordinates, '#12377f', 'pergi');
            if (canShowTripDirections) {
                addDirectionArrows(returnCoordinates, '#e27836', 'pulang');
            }
            status.classList.add('text-emerald-700');
            status.textContent = `Rute pulang-pergi ${result.points.length - 1} titik: ${(result.distance_meters / 1000).toFixed(1)} km · sekitar ${Math.max(1, Math.round(result.duration_seconds / 60))} menit.`;
        } catch (error) {
            status.classList.add('text-rose-700');
            status.textContent = error.message || 'Rute tidak dapat dihitung. Periksa koneksi OSRM lalu coba lagi.';
        } finally {
            routeButton.disabled = false;
        }
    });
};

document.querySelectorAll('[data-address-map]').forEach((container) => {
    initializeAddressMap(container);

    const details = container.closest('details');
    details?.addEventListener('toggle', () => initializeAddressMap(container));
});

document.querySelectorAll('[data-route-map]').forEach(initializeRouteMap);
document.querySelectorAll('[data-courier-route-map]').forEach(initializeCourierRouteMap);

document.querySelectorAll('[data-checkout-pricing]').forEach((form) => {
    const feeElement = form.querySelector('[data-checkout-delivery-fee]');
    const totalElement = form.querySelector('[data-checkout-total]');
    const status = form.querySelector('[data-checkout-shipping-status]');
    const submitButton = form.querySelector('[data-checkout-submit]');
    const savedAddressInputs = [...form.querySelectorAll('input[name="address_id"]')];
    const houseNumberInput = form.querySelector('input[name="house_number"]');
    const recipientNameInput = form.querySelector('input[name="recipient_name"]');
    const latitudeInput = form.querySelector('[data-address-picker] input[name="latitude"]');
    const longitudeInput = form.querySelector('[data-address-picker] input[name="longitude"]');
    const addressPicker = form.querySelector('[data-address-picker]');
    const subtotal = Number.parseInt(form.dataset.orderSubtotal, 10);
    const discount = Number.parseInt(form.dataset.orderDiscount || '0', 10);
    let requestController;
    let quoteTimeout;
    let quoteReady = false;

    if (!feeElement || !totalElement || !status || !submitButton || !Number.isFinite(subtotal) || !Number.isFinite(discount)) {
        return;
    }

    if (form.dataset.deliveryHoliday === 'true') {
        status.classList.add('text-rose-700');
        status.textContent = 'Pengiriman sedang libur. Pesanan baru sementara tidak dapat dibuat.';
        submitButton.disabled = true;
        return;
    }

    const formatCurrency = (amount) => `Rp${new Intl.NumberFormat('id-ID').format(amount)}`;
    const updateQuote = async () => {
        const selectedAddress = savedAddressInputs.find((input) => input.checked);
        if (!selectedAddress) {
            status.classList.add('text-rose-700');
            status.textContent = 'Pilih alamat pengantaran untuk menghitung ongkir.';
            submitButton.disabled = true;
            quoteReady = false;
            return;
        }

        const requestData = { address_id: selectedAddress.value };
        let latitude;
        let longitude;
        if (selectedAddress.value === 'new') {
            latitude = Number.parseFloat(latitudeInput?.value);
            longitude = Number.parseFloat(longitudeInput?.value);
            if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
                status.classList.add('text-rose-700');
                status.textContent = 'Tentukan titik alamat pada peta agar ongkir dapat dihitung.';
                submitButton.disabled = true;
                quoteReady = false;
                feeElement.textContent = '—';
                totalElement.textContent = '—';
                return;
            }
            requestData.latitude = latitude;
            requestData.longitude = longitude;
        } else {
            latitude = Number.parseFloat(selectedAddress.dataset.addressLatitude);
            longitude = Number.parseFloat(selectedAddress.dataset.addressLongitude);
        }

        if (
            Number.isFinite(latitude)
            && Number.isFinite(longitude)
            && isWithinServiceRadius(latitude, longitude, addressPicker) === false
        ) {
            status.classList.add('text-rose-700');
            status.textContent = serviceAreaMessage(addressPicker);
            feeElement.textContent = '—';
            totalElement.textContent = '—';
            submitButton.disabled = true;
            quoteReady = false;
            requestController?.abort();
            return;
        }

        requestController?.abort();
        requestController = new AbortController();
        status.classList.remove('text-rose-700', 'text-emerald-700');
        status.textContent = 'Menghitung jarak jalan pulang-pergi dari depo…';
        feeElement.textContent = 'Menghitung...';
        totalElement.textContent = 'Menghitung...';
        submitButton.disabled = true;
        quoteReady = false;

        try {
            const response = await fetch(form.dataset.shippingQuoteUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify(requestData),
                signal: requestController.signal,
            });
            const result = await response.json();

            if (response.status === 429) {
                throw new Error('Terlalu banyak permintaan ongkir. Tunggu sebentar, lalu coba lagi.');
            }

            if (!response.ok) {
                throw new Error(result.message || 'Ongkir tidak dapat dihitung.');
            }

            feeElement.textContent = formatCurrency(result.delivery_fee);
            totalElement.textContent = formatCurrency(subtotal - discount + result.delivery_fee);
            const loadPointsElement = form.querySelector('[data-checkout-load-points]');
            const capacityBadge = form.querySelector('[data-checkout-capacity-badge]');
            const capacityLabel = form.querySelector('[data-checkout-capacity-label]');
            const capacityStatus = result.capacity_status;
            if (loadPointsElement && capacityStatus) {
                loadPointsElement.textContent = new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                }).format(capacityStatus.load);
            }
            if (capacityBadge && capacityStatus) {
                const statusClasses = {
                    hijau: ['bg-emerald-50', 'text-emerald-700'],
                    kuning: ['bg-amber-50', 'text-amber-800'],
                    merah: ['bg-rose-50', 'text-rose-700'],
                };
                capacityBadge.classList.remove('bg-emerald-50', 'text-emerald-700', 'bg-amber-50', 'text-amber-800', 'bg-rose-50', 'text-rose-700');
                capacityBadge.classList.add(...(statusClasses[capacityStatus.status] || statusClasses.merah));
                capacityBadge.textContent = `${capacityStatus.status.charAt(0).toUpperCase()}${capacityStatus.status.slice(1)} · ${new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                }).format(capacityStatus.percentage)}%`;
            }
            if (capacityLabel && capacityStatus) {
                capacityLabel.textContent = `${capacityStatus.label} · Kapasitas terbesar ${new Intl.NumberFormat('id-ID').format(capacityStatus.capacity)} poin.`;
            }
            status.classList.add('text-emerald-700');
            status.textContent = result.trip_count > 1
                ? `Pesanan dibagi ${result.trip_count} pengiriman: ${result.trip_loads.map((load, index) => `${load} dus/galon (${result.trip_vehicle_types[index]})`).join(' + ')}. Ongkir gabungan ${formatCurrency(result.delivery_fee)}.`
                : `Jarak pulang-pergi ${result.billed_kilometers} km · ${result.vehicle_type} · ${formatCurrency(result.rate_per_km)}/km (minimum ${formatCurrency(result.minimum_fee)}).`;
            quoteReady = true;
            submitButton.disabled = false;
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            status.classList.add('text-rose-700');
            status.textContent = error.message || 'Ongkir belum dapat dihitung. Periksa titik alamat dan koneksi layanan rute.';
            feeElement.textContent = '—';
            totalElement.textContent = '—';
            submitButton.disabled = true;
            quoteReady = false;
        }
    };

    const scheduleQuote = () => {
        window.clearTimeout(quoteTimeout);
        quoteTimeout = window.setTimeout(updateQuote, 250);
    };

    savedAddressInputs.forEach((input) => input.addEventListener('change', () => {
        if (input.value !== 'new') {
            if (houseNumberInput) {
                houseNumberInput.value = input.dataset.addressHouseNumber || '';
            }
            if (recipientNameInput) {
                recipientNameInput.value = input.dataset.addressRecipientName || '';
            }
        } else {
            if (houseNumberInput) {
                houseNumberInput.value = '';
            }
            if (recipientNameInput) {
                recipientNameInput.value = '';
            }
        }
        scheduleQuote();
    }));
    latitudeInput?.addEventListener('change', scheduleQuote);
    longitudeInput?.addEventListener('change', scheduleQuote);

    form.addEventListener('submit', (event) => {
        if (!quoteReady) {
            event.preventDefault();
            status.classList.add('text-rose-700');
            status.textContent = 'Tunggu sampai ongkir berhasil dihitung sebelum membuat pesanan.';
        }
    });

    scheduleQuote();
});

document.querySelectorAll('[data-product-image-input]').forEach((input) => {
    const previewContainer = input.parentElement?.querySelector('[data-product-image-preview-container]');
    const previewImage = previewContainer?.querySelector('[data-product-image-preview]');
    const previewName = previewContainer?.querySelector('[data-product-image-preview-name]');

    if (!previewContainer || !previewImage || !previewName) {
        return;
    }

    let previewUrl;
    input.addEventListener('change', () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = undefined;
        }

        const file = input.files?.[0];
        if (!file) {
            previewContainer.classList.add('hidden');
            previewContainer.classList.remove('flex');
            return;
        }

        previewUrl = URL.createObjectURL(file);
        previewImage.src = previewUrl;
        previewName.textContent = `${file.name} dipilih. Simpan perubahan untuk mengganti foto produk.`;
        previewContainer.classList.remove('hidden');
        previewContainer.classList.add('flex');
    });
});
