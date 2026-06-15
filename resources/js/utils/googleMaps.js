let loadPromise = null;

export function loadGoogleMaps(apiKey) {
    if (!apiKey) {
        return Promise.reject(new Error("Google Maps API key is not configured"));
    }

    if (typeof window !== "undefined" && window.google?.maps) {
        return Promise.resolve();
    }

    if (loadPromise) {
        return loadPromise;
    }

    loadPromise = new Promise((resolve, reject) => {
        const callbackName = `__googleMapsCallback_${Date.now()}`;

        window[callbackName] = () => {
            delete window[callbackName];
            resolve();
        };

        const script = document.createElement("script");
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&loading=async&callback=${callbackName}`;
        script.async = true;
        script.onerror = () => {
            loadPromise = null;
            delete window[callbackName];
            reject(new Error("Failed to load Google Maps"));
        };
        document.head.appendChild(script);
    });

    return loadPromise;
}
