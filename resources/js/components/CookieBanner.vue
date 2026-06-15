<template>
    <div
      v-if="!accepted"
      class="fixed bottom-0 inset-x-0 bg-white border-t p-4 flex flex-col md:flex-row items-center justify-between space-y-2 md:space-y-0 z-50"
    >
      <div class="text-sm text-gray-700">
        We use cookies to improve your experience. 
        <Link :href="policyRoutes.cookies.url()" class="underline">Learn more</Link>.
      </div>
      <div class="flex space-x-2">
        <button
          @click="acceptRequired"
          class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-semibold px-4 py-2 rounded"
        >
          Only accept required cookies
        </button>
        <button
          @click="acceptAll"
          class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2 rounded"
        >
          Accept All Cookies
        </button>
      </div>
    </div>
  </template>
  
  <script setup>
  import { Link, usePage } from '@inertiajs/vue3'
  import Cookies from 'js-cookie'
  import { ref, onMounted } from 'vue'
  import policyRoutes from '@/routes/policies'

  import { loadGoogleAnalytics } from '@/utils/analytics'
  
  const { userCountry } = usePage().props
  const EU = [ 'AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE' ]
  const accepted = ref(!!Cookies.get('cookies_accepted'))
  
  onMounted(() => {
    accepted.value = !!Cookies.get('cookies_accepted')
  })
  
  function acceptAll() {
    // Persist in a cookie (expires in 1 year)
    Cookies.set('cookies_accepted', 'all', { expires: 365 })
    accepted.value = true
    // if EU user, load GA after consent is granted
    const analyticsId = import.meta.env.VITE_GA_MEASUREMENT_ID
    if (analyticsId && EU.includes(userCountry)) {
      loadGoogleAnalytics(analyticsId)
      if (typeof window.gtag === 'function') {
        window.gtag('event', 'page_view', { page_path: window.location.pathname })
      }
    }
  }
  function acceptRequired() {
    Cookies.set('cookies_accepted', 'required', { expires: 365 })
    accepted.value = true
  }
  </script>