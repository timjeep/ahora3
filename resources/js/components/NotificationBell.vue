<template>
    <div class="relative">
      <!-- Notification Bell Button -->
      <button
        @click="toggleDropdown"
        class="relative p-2 text-muted-foreground hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring rounded-full"
        :class="{ 'bg-accent': isOpen }"
      >
        <Bell class="h-6 w-6" />
        
        <!-- Unread Badge -->
        <span
          v-if="unreadCount > 0"
          class="absolute -top-1 -right-1 bg-red-500 dark:bg-red-600 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center"
        >
          {{ unreadCount > 99 ? '99+' : unreadCount }}
        </span>
      </button>
  
      <!-- Dropdown Panel -->
      <div
        v-if="isOpen"
        class="absolute right-0 mt-2 w-80 bg-card rounded-lg shadow-lg border border-border z-50"
      >
        <!-- Header -->
        <div class="px-4 py-3 border-b border-border flex items-center justify-between">
          <h3 class="text-lg font-semibold text-card-foreground">Notifications</h3>
          <div class="flex items-center space-x-2">
            <button
              v-if="unreadCount > 0"
              @click="markAllAsRead"
              class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300"
            >
              Mark all read
            </button>
            <button
              @click="openPreferences"
              class="text-sm text-muted-foreground hover:text-foreground"
            >
              <Settings class="h-4 w-4" />
            </button>
          </div>
        </div>
  
        <!-- Notifications List -->
        <div class="max-h-96 overflow-y-auto">
          <div v-if="loading" class="p-4 text-center text-muted-foreground">
            <Loader2 class="h-6 w-6 animate-spin mx-auto" />
            <p class="mt-2">Loading notifications...</p>
          </div>
          
          <div v-else-if="notifications.length === 0" class="p-4 text-center text-muted-foreground">
            <Bell class="h-8 w-8 mx-auto mb-2 opacity-50" />
            <p>No notifications</p>
          </div>
          
          <div v-else>
            <div
              v-for="notification in notifications"
              :key="notification.id"
              class="px-4 py-3 border-b border-border hover:bg-accent cursor-pointer"
              :class="{ 'bg-blue-50 dark:bg-blue-950/30': !notification.is_read }"
              @click="handleNotificationClick(notification)"
            >
              <div class="flex items-start space-x-3">
                <!-- Icon -->
                <div
                  class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center"
                  :class="getIconColor(notification.notification.color)"
                >
                  <component
                    :is="getIconComponent(notification.notification.icon)"
                    class="h-4 w-4 text-white"
                  />
                </div>
                
                <!-- Content -->
                <div class="flex-1 min-w-0">
                  <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-card-foreground truncate">
                      {{ notification.notification.title }}
                    </p>
                    <div class="flex items-center space-x-2">
                      <span
                        v-if="!notification.is_read"
                        class="w-2 h-2 bg-blue-500 dark:bg-blue-400 rounded-full"
                      ></span>
                      <button
                        @click.stop="dismiss(notification.id)"
                        class="text-muted-foreground hover:text-foreground"
                      >
                        <X class="h-4 w-4" />
                      </button>
                    </div>
                  </div>
                  <p class="text-sm text-muted-foreground mt-1">
                    {{ notification.notification.message }}
                  </p>
                  <p class="text-xs text-muted-foreground opacity-75 mt-1">
                    {{ notification.age }}
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>
  
        <!-- Footer -->
        <div v-if="notifications.length > 0" class="px-4 py-3 border-t border-border">
          <button
            @click="viewAll"
            class="w-full text-center text-sm text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300"
          >
            View all notifications
          </button>
        </div>
      </div>
  
      <!-- Backdrop -->
      <div
        v-if="isOpen"
        @click="closeDropdown"
        class="fixed inset-0 z-40"
      ></div>
    </div>
  </template>
  
  <script setup>
  import axios from 'axios'
  import { Bell, Settings, X, Loader2, Wifi, PlayCircle, Play, CheckCircle, AlertTriangle, Clock, Globe } from 'lucide-vue-next'
  import { ref, onMounted, onUnmounted } from 'vue'

  import { resolveNotificationUrl } from '@/lib/notifications'
  import notificationRoutes from '@/routes/notifications'

  
  const isOpen = ref(false)
  const notifications = ref([])
  const unreadCount = ref(0)
  const loading = ref(false)
  
  // Icon mapping
  const iconMap = {
    'wifi': Wifi,
    'play-circle': PlayCircle,
    'play': Play,
    'check-circle': CheckCircle,
    'alert-triangle': AlertTriangle,
    'clock': Clock,
    'globe': Globe,
    'bell': Bell
  }
  
  const getIconComponent = (iconName) => {
    return iconMap[iconName] || Bell
  }
  
  const getIconColor = (color) => {
    const colorMap = {
      'blue': 'bg-blue-500 dark:bg-blue-600',
      'green': 'bg-green-500 dark:bg-green-600',
      'yellow': 'bg-yellow-500 dark:bg-yellow-600',
      'red': 'bg-red-500 dark:bg-red-600',
      'purple': 'bg-purple-500 dark:bg-purple-600',
      'gray': 'bg-gray-500 dark:bg-gray-600'
    }
    return colorMap[color] || 'bg-blue-500 dark:bg-blue-600'
  }
  
  const toggleDropdown = () => {
    isOpen.value = !isOpen.value
    if (isOpen.value) {
      loadNotifications()
    }
  }
  
  const closeDropdown = () => {
    isOpen.value = false
  }
  
  const loadNotifications = async () => {
    loading.value = true
    try {
      const response = await axios.get(notificationRoutes.data.url(), {
        params: {
          per_page: 10,
          unread_only: false
        }
      })
      
      if (response.data.success) {
        notifications.value = response.data.notifications
        unreadCount.value = response.data.unread_count
      }
    } catch (error) {
      console.error('Failed to load notifications:', error)
    } finally {
      loading.value = false
    }
  }
  
  const loadUnreadCount = async () => {
    try {
      const response = await axios.get(notificationRoutes.unreadCount.url())
      if (response.data.success) {
        unreadCount.value = response.data.unread_count
      }
    } catch (error) {
      console.error('Failed to load unread count:', error)
    }
  }
  
  const markAsReadNotification = async (notification) => {
    if (notification.is_read) {
      return true
    }

    try {
      const response = await axios.post(notificationRoutes['notifications.mark-read'].url({ id: notification.id }))
      
      if (response.data.success) {
        notification.is_read = true
        notification.read_at = new Date().toISOString()
        unreadCount.value = Math.max(0, unreadCount.value - 1)
        return true
      }
    } catch (error) {
      console.error('Failed to mark notification as read:', error)
    }

    return false
  }

  const handleNotificationClick = async (notification) => {
    const url = resolveNotificationUrl(notification)
    if (!url) {
      return
    }

    await markAsReadNotification(notification)
    closeDropdown()
    window.location.href = url
  }
  
  const dismiss = async (notificationId) => {
    try {
      const response = await axios.post(notificationRoutes.dismiss.url({ id: notificationId }))
      
      if (response.data.success) {
        // Update unread count if the dismissed notification was unread (before filtering)
        const dismissedNotification = notifications.value.find(n => n.id === notificationId)
        if (dismissedNotification && !dismissedNotification.is_read) {
          unreadCount.value = Math.max(0, unreadCount.value - 1)
        }
        // Remove from list
        notifications.value = notifications.value.filter(n => n.id !== notificationId)
      }
    } catch (error) {
      console.error('Failed to dismiss notification:', error)
    }
  }
  
  const markAllAsRead = async () => {
    try {
      const response = await axios.post(notificationRoutes.markAllAsRead.url())
      
      if (response.data.success) {
        notifications.value.forEach(notification => {
          notification.is_read = true
          notification.read_at = new Date().toISOString()
        })
        unreadCount.value = 0
      }
    } catch (error) {
      console.error('Failed to mark all as read:', error)
    }
  }
  
  const openPreferences = () => {
    // Navigate to settings preferences page
    window.location.href = notificationRoutes.edit.url()
  }
  
  const viewAll = () => {
    // Navigate to full notifications page
    window.location.href = notificationRoutes.index.url()
  }
  
  // Load unread count on mount
  onMounted(() => {
    loadUnreadCount()
    
    // Smart polling - only poll when user is active and page is visible
    let interval = null
    
    const startPolling = () => {
      if (interval) return
      interval = setInterval(loadUnreadCount, 60000) // Poll every 60 seconds
    }
    
    const stopPolling = () => {
      if (interval) {
        clearInterval(interval)
        interval = null
      }
    }
    
    // Start polling when page becomes visible
    const handleVisibilityChange = () => {
      if (document.hidden) {
        stopPolling()
      } else {
        startPolling()
      }
    }
    
    // Start polling when user becomes active
    const handleUserActivity = () => {
      startPolling()
    }
    
    // Listen for page visibility changes
    document.addEventListener('visibilitychange', handleVisibilityChange)
    
    // Listen for user activity (mouse move, key press, etc.)
    document.addEventListener('mousemove', handleUserActivity)
    document.addEventListener('keypress', handleUserActivity)
    document.addEventListener('click', handleUserActivity)
    
    // Start initial polling
    startPolling()
    
    onUnmounted(() => {
      stopPolling()
      document.removeEventListener('visibilitychange', handleVisibilityChange)
      document.removeEventListener('mousemove', handleUserActivity)
      document.removeEventListener('keypress', handleUserActivity)
      document.removeEventListener('click', handleUserActivity)
    })
  })
  </script>
  