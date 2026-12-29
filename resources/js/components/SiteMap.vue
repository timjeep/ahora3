<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

import { loadGoogleMaps } from '@/utils/googleMaps';

const props = defineProps({
    sites: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['select']);

const mapContainer = ref(null);
const loadError = ref(null);
const isLoading = ref(true);
const page = usePage();
const mapsConfig = computed(() => page.props.google?.maps ?? {});

let map = null;
let markers = [];

function coordinatesFor(site) {
    const latitude = Number.parseFloat(site.latitude ?? site.location?.latitude ?? site.location?.coordinates?.[1]);
    const longitude = Number.parseFloat(site.longitude ?? site.location?.longitude ?? site.location?.coordinates?.[0]);

    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
        return null;
    }

    return { lat: latitude, lng: longitude };
}

const plottedSites = computed(() => props.sites
    .map((site) => ({ site, position: coordinatesFor(site) }))
    .filter((entry) => entry.position));

const missingCount = computed(() => props.sites.length - plottedSites.value.length);

function clearMarkers() {
    markers.forEach((marker) => {
        if (typeof marker.setMap === 'function') {
            marker.setMap(null);
        } else {
            marker.map = null;
        }
    });
    markers = [];
}

async function drawMarkers() {
    if (!map) {
        return;
    }

    clearMarkers();
    const entries = plottedSites.value;
    if (entries.length === 0) {
        return;
    }

    const bounds = new google.maps.LatLngBounds();
    let MarkerClass = null;

    try {
        const library = await google.maps.importLibrary('marker');
        MarkerClass = library.AdvancedMarkerElement;
    } catch {
        MarkerClass = null;
    }

    entries.forEach(({ site, position }) => {
        bounds.extend(position);
        const title = site.identifier ? `${site.identifier} ${site.name || ''}`.trim() : (site.name || 'Site');
        let marker;

        if (MarkerClass && mapsConfig.value.mapId) {
            marker = new MarkerClass({ map, position, title });
        } else {
            marker = new google.maps.Marker({ map, position, title });
        }

        marker.addListener?.('click', () => emit('select', site));
        marker.addEventListener?.('gmp-click', () => emit('select', site));
        markers.push(marker);
    });

    if (entries.length === 1) {
        map.setCenter(entries[0].position);
        map.setZoom(12);
        return;
    }

    map.fitBounds(bounds);
}

async function initMap() {
    if (!mapContainer.value) {
        isLoading.value = false;
        return;
    }

    const apiKey = mapsConfig.value.key;
    if (!apiKey) {
        loadError.value = 'Google Maps is not configured';
        isLoading.value = false;
        return;
    }

    isLoading.value = true;
    loadError.value = null;

    try {
        await loadGoogleMaps(apiKey);
        const options = {
            center: plottedSites.value[0]?.position ?? { lat: 18.2, lng: -66.5 },
            zoom: 6,
        };
        if (mapsConfig.value.mapId) {
            options.mapId = mapsConfig.value.mapId;
        }
        map = new google.maps.Map(mapContainer.value, options);
        await drawMarkers();
    } catch (error) {
        console.error('[SiteMap] failed to load', error);
        loadError.value = 'Unable to load map';
    } finally {
        isLoading.value = false;
    }
}

onMounted(() => {
    initMap();
});

watch(plottedSites, () => {
    if (map) {
        drawMarkers();
    }
});

onUnmounted(() => {
    clearMarkers();
    map = null;
});
</script>

<template>
    <div class="relative h-[32rem] w-full overflow-hidden rounded-md border">
        <div v-if="loadError" class="absolute inset-0 flex items-center justify-center text-sm text-muted-foreground">
            {{ loadError }}
        </div>
        <div v-else-if="isLoading" class="absolute inset-0 flex items-center justify-center text-sm text-muted-foreground">
            Loading map...
        </div>
        <div
            v-else-if="plottedSites.length === 0"
            class="absolute inset-0 flex items-center justify-center text-sm text-muted-foreground"
        >
            No sites with a location.
        </div>
        <div ref="mapContainer" class="h-full w-full" />
        <p v-if="missingCount > 0 && plottedSites.length > 0" class="absolute bottom-2 left-2 rounded bg-white/90 px-2 py-1 text-xs text-gray-700">
            {{ missingCount }} {{ missingCount === 1 ? 'site has' : 'sites have' }} no location
        </p>
    </div>
</template>
