import { Component, OnInit, ViewChild } from '@angular/core';
import { Capacitor } from '@capacitor/core';
import { SalahKey } from 'src/app/models/salah.model';
import { SeoCityPageService } from 'src/app/seo/seo-city-page.service';
import { HOME_POPULAR_CITIES, RAMADAN, citySlug, ramadanCityPath } from 'src/app/seo/seo-content';
import { CalenderComponent } from 'src/app/shared/calender/calender.component';
import { HijriCalendarService } from 'src/app/services/hijri-calendar.service';
import { SettingsService } from 'src/app/services/settings.service';
import { WaqtService } from 'src/app/services/waqt.service';
import { locationOffsetHours } from '../../utils/location-timezone';

interface PrayerSummary {
  key: SalahKey;
  time: Date;
}

interface RamzanMonthRow {
  date: Date;
  hijriLabel: string;
  hijriCompactLabel: string;
  sehri: Date | null;
  iftar: Date | null;
}

@Component({
  selector: 'app-ramzan',
  templateUrl: './ramzan.component.html',
  styleUrls: ['./ramzan.component.scss', './rz-native.scss']
})
export class RamzanComponent implements OnInit {
  selectedYear = new Date().getFullYear();
  selectedMonth = new Date().getMonth() + 1;
  selectedDate = new Date();
  readonly isNativeApp = Capacitor.isNativePlatform();
  /** CR-032 app: the compact month switch drives the calendar (which is hidden on the app). */
  @ViewChild(CalenderComponent) calendar?: CalenderComponent;
  readonly ramadanYear = RAMADAN.gregorianYear;
  ramadanPopular: Array<{ name: string; link: string }> = [];
  ramadanCities: Array<{ name: string; link: string }> = [];
  /** CR-027: Ramadan pages of the other countries' cities, one group per country. */
  ramadanCountries: Array<{ country: string; cities: Array<{ name: string; link: string }> }> = [];

  constructor(
    private readonly settingsService: SettingsService,
    private readonly waqtService: WaqtService,
    private readonly hijriCalendarService: HijriCalendarService,
    private readonly cityPages: SeoCityPageService
  ) {}

  ngOnInit(): void {
    this.selectedDate = new Date(this.selectedYear, this.selectedMonth - 1, new Date().getDate());
    this.hijriCalendarService.loadAdjustments().subscribe();
    if (!this.isNativeApp) {
      void this.loadRamadanCityLinks();
    }
  }

  /** NF-009: links to each city's Ramadan timetable (website only); CR-027: other countries too. */
  private async loadRamadanCityLinks(): Promise<void> {
    const all = await this.cityPages.cities();
    const seen = new Set<string>();
    const india = all
      .filter(city => city.country === 'India' && !seen.has(citySlug(city.city)) && seen.add(citySlug(city.city)))
      .sort((a, b) => a.city.localeCompare(b.city));
    this.ramadanCities = india.map(city => ({ name: city.city, link: ramadanCityPath(city) }));
    const byCountry = new Map<string, Array<{ name: string; link: string }>>();
    for (const city of all.filter(item => item.country && item.country !== 'India')) {
      const list = byCountry.get(city.country!) ?? [];
      list.push({ name: city.city, link: ramadanCityPath(city) });
      byCountry.set(city.country!, list);
    }
    this.ramadanCountries = [...byCountry.entries()]
      .map(([country, cities]) => ({ country, cities: cities.sort((a, b) => a.name.localeCompare(b.name)) }))
      .sort((a, b) => a.country.localeCompare(b.country));
    this.ramadanPopular = HOME_POPULAR_CITIES.map(city => ({ name: city.city, link: ramadanCityPath({ ...city, country: 'India' }) }));
  }

  get locationName(): string {
    const settings = this.settingsService.getCurrentSettings();
    // Empty when no city is set; the template shows the translated "Selected location" instead.
    return settings?.location?.city?.city || settings?.city?.city || '';
  }

  get ramzanMonthRows(): RamzanMonthRow[] {
    const daysInMonth = new Date(this.selectedYear, this.selectedMonth, 0).getDate();

    return Array.from({ length: daysInMonth }, (_, index) => {
      const date = new Date(this.selectedYear, this.selectedMonth - 1, index + 1);
      const prayers = this.getPrayerSummaries(date);
      const hijriParts = this.getHijriParts(date);

      return {
        date,
        hijriLabel: `${hijriParts.hijriDay} ${hijriParts.hijriMonth}`,
        hijriCompactLabel: `${hijriParts.hijriDay} ${this.getCompactHijriMonth(hijriParts.hijriMonth)}`,
        sehri: prayers.find(prayer => prayer.key === 'sahri')?.time ?? null,
        iftar: prayers.find(prayer => prayer.key === 'iftar')?.time ?? null
      };
    });
  }

  onSelectedDateChange(date: Date): void {
    this.selectedDate = new Date(date);
  }

  /** The Sehri table of today (CR-032 app tiles). */
  get todayRow(): RamzanMonthRow | undefined {
    return this.ramzanMonthRows.find(row => this.isToday(row.date));
  }

  get monthTitle(): string {
    const calendar = this.calendar;
    return calendar ? `${calendar.headerMonthLabel} ${calendar.headerHijriMonthLabel}` : '';
  }

  shiftMonth(delta: number): void {
    if (delta < 0) {
      this.calendar?.previousMonth();
    } else {
      this.calendar?.nextMonth();
    }
  }

  onSelectedMonthChange(month: number): void {
    this.selectedMonth = month;
  }

  onSelectedYearChange(year: number): void {
    this.selectedYear = year;
  }

  isToday(date: Date): boolean {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const compareDate = new Date(date);
    compareDate.setHours(0, 0, 0, 0);
    return today.getTime() === compareDate.getTime();
  }

  formatDate(date: Date): string {
    return new Intl.DateTimeFormat('en-IN', {
      day: '2-digit',
      month: 'short',
      year: 'numeric'
    }).format(date);
  }

  formatTime(date: Date): string {
    return new Intl.DateTimeFormat('en-IN', {
      hour: '2-digit',
      minute: '2-digit',
      hour12: true
    }).format(date);
  }

  private getPrayerSummaries(date: Date): PrayerSummary[] {
    const settings = this.settingsService.getCurrentSettings();
    const coordinates = settings?.location?.city?.coordinates;

    if (!coordinates) {
      return [];
    }

    const tzOffset = locationOffsetHours(settings?.location, date);

    const times = this.waqtService.getTimes(
      date,
      coordinates.latitude,
      coordinates.longitude,
      tzOffset,
      settings.calculationMethod ?? 'karachi',
      settings.madhab ?? 'Hanafi',
      {
        sahriOffset: settings.sahriOffset,
        fajrOffset: settings.fajrOffset,
        dhuhrOffset: settings.dhuhrOffset,
        asrOffset: settings.asrOffset,
        iftarOffset: settings.iftarOffset,
        maghribOffset: settings.maghribOffset,
        ishaOffset: settings.ishaOffset
      }
    );

    // The Sehri column is when Sehri ends (end of the window, 3 min before Fajr); Iftar is Maghrib.
    return (['sahri', 'iftar'] as SalahKey[]).map(key => ({
      key,
      time: new Date(key === 'sahri' ? times[key].end : times[key].start)
    }));
  }

  private getHijriParts(gregorianDate: Date): { hijriDay: string; hijriMonth: string } {
    const parts = this.hijriCalendarService.getHijriParts(gregorianDate);

    return {
      hijriDay: parts.day,
      hijriMonth: parts.month
    };
  }

  private getCompactHijriMonth(month: string): string {
    const normalized = month.trim().toLowerCase();
    const compactLabels: Record<string, string> = {
      muharram: 'Muh',
      safar: 'Saf',
      "rabi' al-awwal": 'Rab-I',
      "rabi' al-thani": 'Rab-II',
      'jumada al-awwal': 'Jum-I',
      'jumada al-thani': 'Jum-II',
      rajab: 'Raj',
      shaaban: 'Sha',
      "sha'ban": 'Sha',
      ramadan: 'Ram',
      shawwal: 'Shw',
      'dhu al-qadah': 'Dhu-Q',
      'dhu al-hijjah': 'Dhu-H'
    };

    return compactLabels[normalized] ?? month.slice(0, 3);
  }
}
