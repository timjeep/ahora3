<script setup>
import { usePage } from "@inertiajs/vue3";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";

import { loadGoogleMaps } from "@/utils/googleMaps";

const props = defineProps({
    latitude: {
        type: [Number, String],
        default: null,
    },
    longitude: {
        type: [Number, String],
        default: null,
    },
    zoom: {
        type: Number,
        default: 12,
    },
});

const mapContainer = ref(null);
const loadError = ref(null);
const isLoading = ref(true);

let map = null;
let marker = null;

const page = usePage();
const mapsConfig = computed(() => page.props.google?.maps ?? {});

const coordinates = computed(() => {
    const lat = Number.parseFloat(props.latitude);
    const lng = Number.parseFloat(props.longitude);

    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return null;
    }

    return { lat, lng };
});

const updateMapPosition = () => {
    if (!map || !coordinates.value) {
        return;
    }

    const position = coordinates.value;
    map.setCenter(position);

    if (marker) {
        if (typeof marker.setPosition === "function") {
            marker.setPosition(position);
        } else {
            marker.position = position;
        }
    }
};

const initMap = async () => {
    if (!mapContainer.value || !coordinates.value) {
        isLoading.value = false;
        return;
    }

    const apiKey = mapsConfig.value.key;
    const mapId = mapsConfig.value.mapId;

    if (!apiKey) {
        loadError.value = "Google Maps is not configured";
        isLoading.value = false;
        return;
    }

    isLoading.value = true;
    loadError.value = null;

    try {
        await loadGoogleMaps(apiKey);

        const mapOptions = {
            center: coordinates.value,
            zoom: props.zoom,
        };

        if (mapId) {
            mapOptions.mapId = mapId;
        }

        map = new google.maps.Map(mapContainer.value, mapOptions);

        try {
            const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");
            marker = new AdvancedMarkerElement({
                map,
                position: coordinates.value,
            });
        } catch {
            marker = new google.maps.Marker({
                map,
                position: coordinates.value,
            });
        }
    } catch (error) {
        console.error("[GoogleMap] failed to load", error);
        loadError.value = "Unable to load map";
    } finally {
        isLoading.value = false;
    }
};

onMounted(() => {
    initMap();
});

watch(
    () => [props.latitude, props.longitude],
    () => {
        if (map) {
            updateMapPosition();
            return;
        }

        if (coordinates.value) {
            initMap();
        }
    },
);

watch(
    () => props.zoom,
    (zoom) => {
        if (map && zoom) {
            map.setZoom(zoom);
        }
    },
);

onUnmounted(() => {
    marker = null;
    map = null;
});
</script>

<template>
    <div class="relative h-full min-h-[260px] w-full">
        <div
            v-if="loadError"
            class="absolute inset-0 flex items-center justify-center text-sm text-muted-foreground"
        >
            {{ loadError }}
        </div>
        <div
            v-else-if="isLoading"
            class="absolute inset-0 flex items-center justify-center text-sm text-muted-foreground"
        >
            Loading map...
        </div>
        <div ref="mapContainer" class="h-full min-h-[260px] w-full" />
    </div>
</template>
