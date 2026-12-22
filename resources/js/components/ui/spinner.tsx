import { Icon } from '@/components/icon';

import { cn } from "@/lib/utils"

function Spinner({ className }: { className?: string }) {
  return <Icon name="CircleNotch" weight="bold" label="Loading" className={cn("animate-spin", className)} />
}

export { Spinner }
