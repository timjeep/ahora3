import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

export const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-all disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground hover:bg-primary/90",
        destructive:
          "bg-destructive text-white hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40 dark:bg-destructive/60",
          success: 'bg-green-400 text-secondary-foreground shadow-sm hover:bg-green-400/90',
          warning: 'bg-yellow-400 text-secondary-foreground shadow-sm hover:bg-yellow-400/90',
          caution: 'bg-orange-400 text-secondary-foreground shadow-sm hover:bg-orange-400/90',
        outline:
          "border bg-background shadow-xs hover:bg-accent hover:text-accent-foreground dark:bg-input/30 dark:border-input dark:hover:bg-input/50",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-secondary/80",
          neutral: 'bg-gray-500 text-secondary-foreground shadow-sm hover:bg-gray-500/90',
          edit: 'bg-blue-600 text-secondary-foreground shadow-sm hover:bg-blue-600/90',
          add: 'bg-green-600 text-secondary-foreground shadow-sm hover:bg-green-600/90',
          save: 'bg-green-600 text-secondary-foreground shadow-sm hover:bg-green-600/90',
          delete: 'bg-red-600 text-secondary-foreground shadow-sm hover:bg-red-600/90',
          cancel: 'bg-gray-500 text-secondary-foreground shadow-sm hover:bg-gray-500/90',
          magic: 'bg-purple-600 text-secondary-foreground shadow-sm hover:bg-purple-600/90',
        ghost:
          "hover:bg-accent hover:text-accent-foreground dark:hover:bg-accent/50",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        "default": "h-9 px-4 py-2 has-[>svg]:px-3",
        "sm": "h-8 rounded-md gap-1.5 px-3 has-[>svg]:px-2.5",
        "lg": "h-10 rounded-md px-6 has-[>svg]:px-4",
        "icon": "size-9",
        "icon-sm": "size-8",
        "icon-lg": "size-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
