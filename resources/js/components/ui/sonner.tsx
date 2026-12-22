import { Toaster as Sonner } from 'sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';

export function Toaster() {
    useFlashToast();

    return <Sonner theme="light" position="bottom-right" richColors />;
}
