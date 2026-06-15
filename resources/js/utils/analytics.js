// resources/js/utils/analytics.js
export function loadGoogleAnalytics(id) {
    if (!id) {
      return;
    }

    if (typeof window !== 'undefined' && typeof window.gtag === 'function') {
      return;
    }

    if (document.querySelector(`script[src*="googletagmanager.com/gtag/js?id=${id}"]`)) {
      return;
    }

    // load gtag.js
    const s = document.createElement('script');
    s.src   = `https://www.googletagmanager.com/gtag/js?id=${id}`;
    s.async = true;
    document.head.appendChild(s);
  
    // insert config
    const inline = document.createElement('script');
    inline.innerHTML = `
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());
      gtag('config', '${id}', { send_page_view: false });
    `;
    document.head.appendChild(inline);
  }