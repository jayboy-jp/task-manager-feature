import { Toaster as Sonner, type ToasterProps } from 'sonner';
import { useTheme } from '@/hooks/use-theme';

/**
 * Toasts: 5s (pause on hover and focus), bottom-right; sonner moves them to the bottom-centre on phones.
 * Import `toast` from 'sonner' directly. Every error toast must also exist inline: nothing critical lives only here.
 */
export function Toaster(props: ToasterProps) {
  const { theme } = useTheme();
  return (
    <Sonner
      theme={theme}
      position="bottom-right"
      duration={5000}
      closeButton
      toastOptions={{
        classNames: { toast: 'rounded-lg shadow-md', actionButton: '!bg-primary !text-primary-foreground' },
      }}
      {...props}
    />
  );
}
