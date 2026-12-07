import { NgModule } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Routes } from '@angular/router';
import { TranslateModule } from '@ngx-translate/core';
import { ScreenHeaderComponent } from 'src/app/shared/screen-header/screen-header.component';
import { MethodologyComponent } from './methodology.component';

const routes: Routes = [
  { path: '', component: MethodologyComponent }
];

@NgModule({
  declarations: [MethodologyComponent],
  imports: [
    CommonModule,
    RouterModule.forChild(routes),
    TranslateModule.forChild(),
    ScreenHeaderComponent
  ]
})
export class MethodologyModule { }
