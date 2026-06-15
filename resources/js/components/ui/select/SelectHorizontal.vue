<script setup>
    import { computed } from 'vue'
    import { trans } from 'laravel-vue-i18n'
    
    const props = defineProps({
      options: {
        type: [Array, Object],
        required: false,
        default: () => [],
      },
      dataType: {
        type: String,
        required: false,
        default: 'list'
      },
      keyIndex: {
        type: String,
        required: false,
        default: 'id'
      },
      valueIndex: {
        type: String,
        required: false,
        default: 'name'
      },
      buttonClass: {
        type: String,
        required: false,
        default: 'py-2'
      },
      multiple: {
        type: Boolean,
        required: false,
        default: false
      },
      modelValue: { required: false },
      disabled: {
        type: Boolean,
        required: false,
        default: false
      }
    })
    const emit = defineEmits(['update:modelValue'])
    
    // Variant → color map matching Button variants
    const variantColors = {
      default:     { bg: 'bg-primary',      text: 'text-primary-foreground',   hover: 'hover:bg-primary/90',      border: 'border-primary',      ring: 'focus:ring-primary/50' },
      destructive: { bg: 'bg-destructive',   text: 'text-destructive-foreground', hover: 'hover:bg-destructive/90',  border: 'border-destructive',  ring: 'focus:ring-destructive/50' },
      success:     { bg: 'bg-green-400',     hover: 'hover:bg-green-400/90',    border: 'border-green-400',    ring: 'focus:ring-green-400/50' },
      warning:     { bg: 'bg-yellow-400',    hover: 'hover:bg-yellow-400/90',   border: 'border-yellow-400',   ring: 'focus:ring-yellow-400/50' },
      caution:     { bg: 'bg-orange-400',    hover: 'hover:bg-orange-400/90',   border: 'border-orange-400',   ring: 'focus:ring-orange-400/50' },
      outline:     { bg: 'bg-accent',        text: 'text-accent-foreground',   hover: 'hover:bg-accent/90',       border: 'border-accent',       ring: 'focus:ring-accent/50' },
      secondary:   { bg: 'bg-secondary',     text: 'text-secondary-foreground', hover: 'hover:bg-secondary/80',    border: 'border-secondary',    ring: 'focus:ring-secondary/50' },
      neutral:     { bg: 'bg-gray-500',      hover: 'hover:bg-gray-500/90',     border: 'border-gray-500',     ring: 'focus:ring-gray-500/50' },
      edit:        { bg: 'bg-blue-600',      hover: 'hover:bg-blue-600/90',     border: 'border-blue-600',     ring: 'focus:ring-blue-600/50' },
      add:         { bg: 'bg-green-600',     hover: 'hover:bg-green-600/90',    border: 'border-green-600',    ring: 'focus:ring-green-600/50' },
      save:        { bg: 'bg-green-600',     hover: 'hover:bg-green-600/90',    border: 'border-green-600',    ring: 'focus:ring-green-600/50' },
      delete:      { bg: 'bg-red-600',       hover: 'hover:bg-red-600/90',      border: 'border-red-600',      ring: 'focus:ring-red-600/50' },
      cancel:      { bg: 'bg-gray-500',      hover: 'hover:bg-gray-500/90',     border: 'border-gray-500',     ring: 'focus:ring-gray-500/50' },
      magic:       { bg: 'bg-purple-600',    hover: 'hover:bg-purple-600/90',   border: 'border-purple-600',   ring: 'focus:ring-purple-600/50' },
    }
    const defaultVariantColor = variantColors.default

    // Normalize each entry into { label, value, icon, variant, description? }:
    //
    // - If obj.label && obj.value exist, use them directly.
    // - Otherwise, assume exactly one key in the object; that key is `label`, its value is `value`.
    const normalizedOptions = computed(() => {
      const options = props.options ?? []

      // Case A: options is an Array
      if (Array.isArray(options)) {
        return options.map((opt) => {
          if (
            opt &&
            Object.prototype.hasOwnProperty.call(opt, 'label') &&
            Object.prototype.hasOwnProperty.call(opt, 'value')
          ) {
            return {
              label: opt.label,
              value: opt.value,
              icon: opt.icon || null,
              variant: opt.variant || null,
              description: opt.description ?? null,
            }
          }
          const [firstKey] = Object.keys(opt || {})
          return {
            label: firstKey,
            value: opt[firstKey],
            icon: null,
            variant: null,
            description: opt.description ?? null,
          }
        })
      }
    
      // Case B: options is a plain Object (e.g. { "Daily": "daily", "Weekly": "weekly" })
      if (options && typeof options === 'object') {
        return Object.entries(options).map(([key, val]) => ({
        label: val,
        value: key,
        icon: null,
        variant: null,
        description: null,
      }))
      }

      return []
    })

    const selectedDescriptionDisplay = computed(() => {
      if (props.multiple) {
        const vals = selectedValuesArray()
        const parts = vals
          .map((v) => {
            const opt = normalizedOptions.value.find((o) => o.value === v)
            return opt?.description ? String(trans(opt.description)) : null
          })
          .filter(Boolean)
        return parts.length ? parts.join('\n') : ''
      }
      const opt = normalizedOptions.value.find((o) => o.value === props.modelValue)
      return opt?.description ? String(trans(opt.description)) : ''
    })

    function selectedValuesArray() {
      return Array.isArray(props.modelValue) ? props.modelValue : []
    }

    function isOptionSelected(value) {
      if (props.multiple) {
        return selectedValuesArray().includes(value)
      }
      return value === props.modelValue
    }

    function select(val) {
      if (props.disabled) {
        return
      }
      if (props.multiple) {
        const current = selectedValuesArray()
        const i = current.indexOf(val)
        const next =
          i === -1 ? [...current, val] : current.filter((v) => v !== val)
        emit('update:modelValue', next)
        return
      }
      if (val !== props.modelValue) {
        emit('update:modelValue', val)
      }
    }
    
    function getVariantColor(opt) {
      if (opt?.variant && variantColors[opt.variant]) {
        return variantColors[opt.variant]
      }
      return defaultVariantColor
    }

    function buttonClasses(idx, value) {
      const isSelected = isOptionSelected(value)
      const opt = normalizedOptions.value[idx]
      const vc = getVariantColor(opt)
    
      let classes =
        `px-4 ${props.buttonClass} text-sm font-medium focus:z-10 focus:outline-none focus:ring-2 focus:ring-offset-2 ${vc.ring} `
    
      if (props.disabled) {
        if (isSelected) {
          // When disabled but selected, show selected styling with reduced opacity
          classes += `${vc.bg} ${vc.text || 'text-white'} opacity-75 cursor-not-allowed `
        } else {
          // When disabled and not selected, show gray disabled styling
          classes += 'bg-gray-100 text-gray-400 cursor-not-allowed opacity-50 dark:bg-gray-800 dark:text-gray-500 '
        }
      } else if (isSelected) {
        classes += `${vc.bg} ${vc.text || 'text-white'} `
      } else {
        classes +=
          'bg-white text-gray-700 hover:bg-gray-50 hover:text-gray-900 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-gray-100 '
      }
    
      if (idx === 0) {
        classes += `rounded-l-md border ${vc.border} `
      } else if (idx === normalizedOptions.value.length - 1) {
        classes += `rounded-r-md border ${vc.border} border-l-0 `
      } else {
        classes += `border ${vc.border} border-l-0 `
      }
    
      return classes
    }
    </script>
    <template>
      <div class="flex flex-col gap-1.5">
        <div class="inline-flex rounded-md shadow-sm" role="group">
          <button
            v-if="dataType=='list'"
            v-for="(opt, idx) in normalizedOptions"
            :key="opt.value"
            type="button"
            :disabled="disabled"
            @click="select(opt.value)"
            :class="buttonClasses(idx, opt.value)"
          >
            <component v-if="opt.icon" :is="opt.icon" class="w-4 h-4 inline-block mr-1" />
            {{ opt.label }}
          </button>
          <button
            v-if="dataType=='object'"
            v-for="(opt, idx) in normalizedOptions"
            :key="opt[keyIndex]"
            type="button"
            :disabled="disabled"
            @click="select(opt[valueIndex])"
            :class="buttonClasses(idx, opt[valueIndex])"
          >
            <component v-if="opt.icon" :is="opt.icon" class="w-4 h-4 inline-block mr-1" />
            {{ opt.label }}
          </button>
        </div>
        <p
          v-if="selectedDescriptionDisplay"
          class="text-sm text-muted-foreground whitespace-pre-line"
        >
          {{ selectedDescriptionDisplay }}
        </p>
      </div>
    </template>