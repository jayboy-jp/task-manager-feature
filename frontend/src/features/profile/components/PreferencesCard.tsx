import { SegmentedControl } from '@/components/ui/segmented-control';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { setShortcutsEnabled, useShortcutsEnabled } from '@/hooks/use-hotkeys';
import { useTheme, type Density } from '@/hooks/use-theme';
import { SettingsCard } from './SettingsCard';

export function PreferencesCard() {
  const { density, setDensity } = useTheme();
  const shortcuts = useShortcutsEnabled();

  return (
    <SettingsCard title="Preferences" description="Saved in this browser only.">
      <div className="flex flex-col gap-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="text-sm font-medium">Density</p>
            <p className="text-xs text-muted-foreground">Compact fits more rows on screen.</p>
          </div>
          <SegmentedControl<Density>
            aria-label="Density"
            value={density}
            onValueChange={setDensity}
            options={[
              { value: 'comfortable', label: 'Comfortable' },
              { value: 'compact', label: 'Compact' },
            ]}
          />
        </div>

        <div className="flex items-center justify-between gap-3">
          <div>
            <Label htmlFor="shortcuts-switch">Keyboard shortcuts</Label>
            <p className="text-xs text-muted-foreground">Single-key shortcuts such as N for a new task.</p>
          </div>
          <Switch id="shortcuts-switch" checked={shortcuts} onCheckedChange={setShortcutsEnabled} />
        </div>
      </div>
    </SettingsCard>
  );
}
