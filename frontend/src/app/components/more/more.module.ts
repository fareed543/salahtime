import { NgModule } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Routes } from '@angular/router';
import { TranslateModule } from '@ngx-translate/core';
import { MoreComponent } from './more.component';

const routes: Routes = [
  {
    path: '',
    component: MoreComponent
  }
];

/** CR-032: the Android app's More tab (worship, community, settings, rate, share, privacy). */
@NgModule({
  declarations: [MoreComponent],
  imports: [CommonModule, RouterModule.forChild(routes), TranslateModule.forChild()]
})
export class MoreModule {}
