import { NgModule } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Routes } from '@angular/router';
import { TranslateModule } from '@ngx-translate/core';
import { SharedModule } from 'src/app/shared/shared.module';
import { PRAYER_PAGES } from 'src/app/seo/seo-content';
import { PrayerFocusComponent } from './prayer-focus.component';

// CR-006: /<slug>/<country>/<city> only. Bare /<slug> URLs (e.g. /ishraq-time) redirect to /namaz-timings
// in .htaccess, so no page ever shows a default city. The component sets the final title, description
// and canonical once it knows the city; data.seo covers the first paint.
const routes: Routes = PRAYER_PAGES.map(page => {
  const seo = { title: page.genericTitle, description: page.summary };
  return { path: `${page.slug}/:country/:city`, component: PrayerFocusComponent, data: { prayerSlug: page.slug, seo } };
});

@NgModule({
  declarations: [PrayerFocusComponent],
  imports: [
    CommonModule,
    RouterModule.forChild(routes),
    TranslateModule.forChild(),
    SharedModule
  ]
})
export class PrayerFocusModule { }
