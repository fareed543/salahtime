import { inject, NgModule } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Routes, Route, UrlSegment } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { TranslateModule } from '@ngx-translate/core';
import { SharedModule } from 'src/app/shared/shared.module';
import { SettingsDialogModule } from 'src/app/shared/dialogs/settings-dialog/settings-dialog.module';
import { SalahtimeComponent } from './salahtime.component';
import { SalahtimeCurrentTimeComponent } from './current-time/current-time.component';
import { CountryCitiesComponent, locationSlug } from './country-cities.component';
import { PrayerTimesPageComponent } from './prayer-times-page.component';
import { CityMonthComponent } from './city-month/city-month.component';
import { WebPrayerTimesComponent } from './web-prayer-times/web-prayer-times.component';
import { AllPrayerTimesModule } from '../all-prayer-times/all-prayer-times.module';
import { LocationService } from 'src/app/services/location.service';
import { map } from 'rxjs';

const routes: Routes = [
  {
    path: '',
    component: PrayerTimesPageComponent
  },
  {
    // NF-010: monthly timetable, /namaz-timings/india/chennai/november-2026; the page sets its own SEO.
    path: ':country/:city/:month',
    component: CityMonthComponent,
    data: { seoManaged: true }
  },
  {
    path: ':country/:city',
    component: PrayerTimesPageComponent
  },
  {
    path: ':country',
    component: CountryCitiesComponent,
    canMatch: [(_route: Route, segments: UrlSegment[]) => inject(LocationService).getOfflineLocationsList().pipe(
      map(locations => locations.some(city => locationSlug(city.country ?? '') === segments[0]?.path))
    )]
  },
  {
    path: ':city',
    component: PrayerTimesPageComponent
  }
];

@NgModule({
  declarations: [
    SalahtimeComponent,
    CountryCitiesComponent,
    SalahtimeCurrentTimeComponent,
    PrayerTimesPageComponent,
    CityMonthComponent,
    WebPrayerTimesComponent
  ],
  imports: [
    CommonModule,
    FormsModule,
    RouterModule.forChild(routes),
    TranslateModule.forChild(),
    SharedModule,
    SettingsDialogModule,
    AllPrayerTimesModule
  ]
})
export class SalahtimeModule { }
