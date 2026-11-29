import { Component, Inject, NgZone, OnDestroy, OnInit } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialogRef } from '@angular/material/dialog';
import { Capacitor, PluginListenerHandle } from '@capacitor/core';
import { AZAN_SOUND_FILE_BY_ID, AzanOption } from 'src/app/models/azan.model';
import { AzanAlarmNative } from 'src/app/plugins/azan-alarm.plugin';
import { AzanService } from 'src/app/services/azan.service';

export interface AzanReminderDialogData {
  selectedAzanId: string;
  salahName: string;
}

export interface AzanReminderDialogResult {
  azanId: string;
}

@Component({
  selector: 'app-azan-reminder-dialog',
  templateUrl: './azan-reminder-dialog.component.html',
  styleUrls: ['./azan-reminder-dialog.component.scss']
})
export class AzanReminderDialogComponent implements OnInit, OnDestroy {
  azanOptions: AzanOption[] = [];
  selectedAzanId: string;
  playingAzanId: string | null = null;

  private previewAudio: HTMLAudioElement | null = null;
  /** CR-032: the app plays the preview from res/raw (its APK has no web copy of the mp3s); the website uses Audio. */
  private readonly nativePreview = Capacitor.isNativePlatform();
  private previewEndedHandle: PluginListenerHandle | null = null;

  constructor(
    @Inject(MAT_DIALOG_DATA) public data: AzanReminderDialogData,
    private dialogRef: MatDialogRef<AzanReminderDialogComponent, AzanReminderDialogResult>,
    private azanService: AzanService,
    private zone: NgZone
  ) {
    this.selectedAzanId = data.selectedAzanId;
  }

  ngOnInit(): void {
    this.azanService.getAzanOptions().subscribe((options) => {
      this.azanOptions = options;
      if (!this.azanOptions.some((option) => option.id === this.selectedAzanId)) {
        this.selectedAzanId = 'default';
      }
    });
  }

  ngOnDestroy(): void {
    this.stopPreview();
    void this.previewEndedHandle?.remove();
    this.previewEndedHandle = null;
  }

  close(): void {
    this.dialogRef.close();
  }

  save(): void {
    this.dialogRef.close({ azanId: this.selectedAzanId });
  }

  togglePreview(option: AzanOption): void {
    if (!option.file) {
      this.stopPreview();
      return;
    }

    if (this.playingAzanId === option.id) {
      this.stopPreview();
      return;
    }

    this.stopPreview();
    if (this.nativePreview) {
      this.playNativePreview(option);
      return;
    }
    const previewUrl = this.azanService.getPreviewUrl(option);
    if (!previewUrl) {
      return;
    }

    this.previewAudio = new Audio(previewUrl);
    this.previewAudio.onended = () => {
      this.playingAzanId = null;
    };
    this.playingAzanId = option.id;
    void this.previewAudio.play().catch(() => {
      this.playingAzanId = null;
    });
  }

  private playNativePreview(option: AzanOption): void {
    const sound = (AZAN_SOUND_FILE_BY_ID[option.id] ?? '').replace(/\.mp3$/i, '');
    if (!sound) {
      return;
    }
    this.playingAzanId = option.id;
    void (async () => {
      try {
        if (!this.previewEndedHandle) {
          this.previewEndedHandle = await AzanAlarmNative.addListener('previewEnded', () =>
            this.zone.run(() => { this.playingAzanId = null; }));
        }
        await AzanAlarmNative.preview({ sound });
      } catch {
        this.zone.run(() => { this.playingAzanId = null; });
      }
    })();
  }

  private stopPreview(): void {
    if (this.nativePreview && this.playingAzanId) {
      void AzanAlarmNative.stopPreview().catch(() => undefined);
    }
    if (this.previewAudio) {
      this.previewAudio.pause();
      this.previewAudio.currentTime = 0;
      this.previewAudio = null;
    }
    this.playingAzanId = null;
  }
}
