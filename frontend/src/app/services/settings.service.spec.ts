import { SettingsService } from './settings.service';

describe('SettingsService Dhuhr migration (SEO item 1)', () => {
  const KEY = 'salahSettings';

  beforeEach(() => localStorage.clear());
  afterEach(() => localStorage.clear());

  it('moves a Dhuhr offset of 5 saved before version 2 to 0, once', async () => {
    localStorage.setItem(KEY, JSON.stringify({ calculationMethod: 'karachi', madhab: 'Hanafi', dhuhrOffset: 5 }));
    const service = new SettingsService();
    await service.init();
    const settings = service.getCurrentSettings();
    expect(settings.dhuhrOffset).toBe(0);
    expect(settings.settingsVersion).toBe(2);
  });

  it('keeps a Dhuhr offset of 5 that the visitor chose after version 2', async () => {
    localStorage.setItem(KEY, JSON.stringify({ calculationMethod: 'karachi', madhab: 'Hanafi', dhuhrOffset: 5, settingsVersion: 2 }));
    const service = new SettingsService();
    await service.init();
    expect(service.getCurrentSettings().dhuhrOffset).toBe(5);
  });

  it('keeps other legacy Dhuhr offsets unchanged', async () => {
    localStorage.setItem(KEY, JSON.stringify({ calculationMethod: 'karachi', madhab: 'Hanafi', dhuhrOffset: 3 }));
    const service = new SettingsService();
    await service.init();
    expect(service.getCurrentSettings().dhuhrOffset).toBe(3);
  });
});
