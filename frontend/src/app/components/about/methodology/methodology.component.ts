import { Component } from '@angular/core';
import { SettingsData } from 'src/app/models/salah.model';
import { SettingsService } from 'src/app/services/settings.service';

/** The same calculation table as the About page (about.component.ts), so the two cannot drift. */
@Component({
  selector: 'app-methodology',
  templateUrl: './methodology.component.html'
})
export class MethodologyComponent {
  readonly methods = SettingsData
    .filter((method) => method.enabled && method.angles)
    .map((method) => ({
      id: method.id,
      translationKey: method.translationKey,
      fajrAngle: method.angles!.fajr,
      ishaAngle: method.fixedIshaMinutes != null ? null : method.angles!.isha,
      ishaMinutes: method.fixedIshaMinutes ?? null
    }));

  constructor(private readonly settingsService: SettingsService) {}

  get selectedMethodId(): string {
    return this.settingsService.getCurrentSettings()?.calculationMethod ?? 'karachi';
  }
}
