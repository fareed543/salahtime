import { Capacitor } from '@capacitor/core';
import { Component } from '@angular/core';
import { Observable } from 'rxjs';
import { DialogConfig, DialogService } from 'src/app/services/dialog.service';

@Component({
  selector: 'app-dialog-host',
  templateUrl: './dialog-host.component.html',
  styleUrls: ['./dialog-host.component.scss']
})
export class DialogHostComponent {
  /** CR-032 app: every dialog is a bottom sheet anchored to the bottom edge (prototype sheets). */
  readonly isNativeApp = Capacitor.isNativePlatform();

  readonly dialog$: Observable<DialogConfig | null>;

  constructor(private dialogService: DialogService) {
    this.dialog$ = this.dialogService.dialog$;
  }

  close(): void {
    this.dialogService.close();
  }

  onBackdropClick(dialog: DialogConfig): void {
    if (dialog.closeOnBackdrop !== false) {
      this.close();
    }
  }
}
