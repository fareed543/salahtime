import { Capacitor } from '@capacitor/core';
import { Component, HostListener, OnInit, ViewChild } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { LocalStorageService } from 'src/app/services/local-storage.service';
import { NotifyService } from 'src/app/services/notify.service';
import { RamadanApiService } from 'src/app/services/ramadan-api.service';
import { AppTranslateService } from 'src/app/services/translate.service';
import { ScreenHeaderAction } from 'src/app/shared/screen-header/screen-header.component';
import { BackNavigationService } from 'src/app/services/back-navigation.service';
import {
  PROGRAM_TYPE_ICONS,
  ProgramType,
  getProgramId,
  getProgramType,
  isProgramActive,
  isProgramExpired,
  parseProgramDate
} from './program-utils';
import { AreaChoice } from './area-picker/area-picker.component';
import { ProgramQrService } from './program-qr.service';
import { ProgramScanService } from './program-scan.service';
import { ScanResult } from './scan-result/scan-result.component';
import { ProgramConsoleComponent } from './program-console/program-console.component';
import { SITE_URL } from 'src/app/seo/seo-content';

/** CR-024: same rule as a masjid group link (api/models/MasjidDetail.php WHATSAPP_PATTERN). */
const WHATSAPP_PATTERN = /^https:\/\/(chat\.whatsapp\.com|wa\.me|(www\.)?whatsapp\.com)\/\S+$/i;

@Component({
  selector: 'app-programs',
  templateUrl: './programs.component.html',
  styleUrls: ['./programs.component.scss', '../community-native.scss']
})
export class ProgramsComponent implements OnInit {
  /** CR-032: the Android app uses the prototype community layout (cm-native). */
  readonly isNativeApp = Capacitor.isNativePlatform();
  programs: any[] = [];
  // NF-012 rev: area picked or typed in the form (see app-area-picker).
  areaChoice: AreaChoice | null = null;
  activeTab: 'active' | 'mine' = 'active';
  loading = false;
  // Program whose row "more actions" menu is open.
  openMenuId: string | null = null;
  error = '';
  selectedProgram: any = null;
  qrDataUrl: string | null = null;
  /** NF-025: the full-screen green / red card after a scan. */
  scanResult: ScanResult | null = null;
  @ViewChild(ProgramConsoleComponent) console?: ProgramConsoleComponent;
  private qrKey = '';
  detailMode = false;
  /** CR-032 app: /programs/:id/console shows only the program console (prototype s-console). */
  consoleOnly = false;
  createMode = false;
  editMode = false;
  saving = false;
  editForm = {
    name: '',
    code: '',
    start_date: '',
    end_date: '',
    contact_number: '',
    email: '',
    whatsapp_group_url: '',
    description: '',
    status: 'active',
    program_type: 'general',
    registration_allowed: true,
    max_participants: 100,
    waitlist_enabled: true,
    id_halqa: '',
    radius_km: 10,
    open_to: 'both'
  };

  constructor(
    private ramadanService: RamadanApiService,
    private localStorageService: LocalStorageService,
    private route: ActivatedRoute,
    private router: Router,
    private backNavigation: BackNavigationService,
    public i18n: AppTranslateService,
    private notify: NotifyService,
    private programQr: ProgramQrService,
    private programScan: ProgramScanService
  ) {}

  ngOnInit(): void {
    this.consoleOnly = !!this.route.snapshot.data?.['consoleOnly'];
    this.route.paramMap.subscribe(params => {
      const programId = params.get('id');
      this.detailMode = !!programId;
      this.loadPrograms(programId);
    });
  }

  get isLoggedIn(): boolean {
    return !!this.localStorageService.getItem<any>('userInfo');
  }

  get headerTitle(): string {
    if (this.createMode) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.ADD_PROGRAM', {});
    }

    return this.detailMode
      ? (this.selectedProgram?.name || this.i18n.translateWithParams('PROGRAM_PAGE.DETAILS', {}))
      : this.i18n.translateWithParams('PROGRAM_PAGE.TITLE', {});
  }

  get headerSubtitle(): string {
    if (!this.detailMode || this.editMode || !this.selectedProgram) {
      return '';
    }

    const status = this.isExpiredProgram(this.selectedProgram)
      ? this.i18n.translateWithParams('PROGRAM_PAGE.ENDED', {})
      : this.getStatusLabel(this.selectedProgram);
    return [this.getProgramTypeLabel(this.selectedProgram), status].filter(Boolean).join(' · ');
  }

  // Cached per state so the header gets the same array instance between change-detection passes.
  private headerActionsKey = '';
  private headerActionsCache: ScreenHeaderAction[] = [];

  get headerActions(): ScreenHeaderAction[] {
    const canEdit = this.detailMode && !this.editMode && this.canEditSelectedProgram;
    const canDelete = this.detailMode && !this.editMode && this.canDeleteProgram(this.selectedProgram);
    const canScan = this.detailMode && !this.editMode && this.canScanToday;
    const canConsole = this.detailMode && !this.editMode && !this.consoleOnly && this.isNativeApp && this.isProgramTeam(this.selectedProgram);
    const key = [this.detailMode, canEdit, canDelete, canScan, canConsole, this.i18n.current()].join('|');
    if (key !== this.headerActionsKey) {
      this.headerActionsKey = key;
      const t = (k: string) => this.i18n.translateWithParams(k, {});
      this.headerActionsCache = this.detailMode
        ? [
          // NF-025: the team scans subscribers' passes on program days.
          ...(canScan ? [{ id: 'scan', icon: 'bi-qr-code-scan', ariaLabel: t('PROGRAM_SCAN.TITLE') }] : []),
          ...(canConsole ? [{ id: 'console', icon: 'bi-box-seam', ariaLabel: t('PROGRAM_CONSOLE.TITLE') }] : []),
          ...(canEdit ? [{ id: 'edit', icon: 'bi-pencil', ariaLabel: t('PROGRAM_PAGE.EDIT') }] : []),
          ...(canDelete ? [{ id: 'delete', icon: 'bi-trash', ariaLabel: t('PROGRAM_PAGE.DELETE') }] : [])
        ]
        : [{ id: 'create', icon: 'bi-plus-lg', ariaLabel: t('PROGRAM_PAGE.ADD_PROGRAM') }];
    }
    return this.headerActionsCache;
  }

  /** Admins and volunteers manage the team in the console. */
  isProgramTeam(program: any): boolean {
    return program?.viewer_role === 'admin' || program?.viewer_role === 'volunteer';
  }

  onHeaderAction(action: ScreenHeaderAction): void {
    switch (action.id) {
      case 'console':
        void this.router.navigate(['/programs', this.getProgramId(this.selectedProgram), 'console']);
        break;
      case 'create':
        this.startCreate();
        break;
      case 'edit':
        this.enableEdit();
        break;
      case 'delete':
        this.deleteProgram(this.selectedProgram);
        break;
      case 'scan':
        void this.startScan();
        break;
    }
  }

  /* ---------------------------------------------------------------- NF-025 scan */

  /** Team member, program running today (IST date of the device; the API checks again). */
  get canScanToday(): boolean {
    const program = this.selectedProgram;
    const role = program?.viewer_role;
    if (!program || (role !== 'admin' && role !== 'volunteer') || this.isExpiredProgram(program)) {
      return false;
    }
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
    return String(program.status ?? 'active').toLowerCase() === 'active'
      && today >= String(program.start_date ?? '') && today <= String(program.end_date ?? '');
  }

  get showPassCard(): boolean {
    return this.selectedProgram?.viewer_role === 'subscriber' && (this.selectedProgram?.enrolment_status ?? 'enrolled') === 'enrolled';
  }

  async startScan(): Promise<void> {
    const outcome = await this.programScan.scan();
    if (outcome.kind === 'web') {
      this.notify.info(this.i18n.translateWithParams('PROGRAM_SCAN.WEB_ONLY', {}));
      this.console?.openDistribution();
      return;
    }
    if (outcome.kind === 'installing') {
      this.notify.info(this.i18n.translateWithParams('PROGRAM_SCAN.INSTALLING', {}));
      return;
    }
    if (outcome.kind === 'error') {
      this.notify.error(outcome.message || this.i18n.translateWithParams('PROGRAM_SCAN.INVALID', {}));
      return;
    }
    if (outcome.kind === 'cancelled') {
      this.scanResult = null;
      return;
    }
    this.ramadanService.programCollect(this.getProgramId(this.selectedProgram), { pass: outcome.text }).subscribe({
      next: (response) => {
        this.scanResult = { kind: 'ok', member: response?.member, packets: response?.collected?.packets, at: response?.collected?.at };
        void this.buzz('ok');
        this.console?.refreshDistribution();
      },
      error: (error) => {
        const body = error?.error ?? {};
        this.scanResult = body.code === 'duplicate'
          ? { kind: 'duplicate', member: body.member, at: body.collected?.at, by: body.collected?.by, packets: body.collected?.packets }
          : { kind: 'invalid', reason: body.code || 'bad_pass' };
        void this.buzz('bad');
      }
    });
  }

  closeScan(): void {
    this.scanResult = null;
  }

  private async buzz(kind: 'ok' | 'bad'): Promise<void> {
    try {
      const { Haptics, NotificationType } = await import('@capacitor/haptics');
      await Haptics.notification({ type: kind === 'ok' ? NotificationType.Success : NotificationType.Error });
    } catch {
      // No vibration on the web.
    }
  }

  onBack(): void {
    // Create and edit forms live on the current URL, so Back closes the form instead of navigating.
    if (this.createMode) {
      this.backToList();
      return;
    }

    if (this.editMode) {
      this.cancelEdit();
      return;
    }

    this.backNavigation.back(this.detailMode ? ['/programs'] : ['/']);
  }

  /* ---------------------------------------------------- list row helpers */

  trackByProgram = (_: number, program: any): string => this.getProgramId(program);

  getProgramType(program: any): ProgramType {
    return getProgramType(program);
  }

  getProgramTypeIcon(program: any): string {
    return PROGRAM_TYPE_ICONS[this.getProgramType(program)];
  }

  getProgramTypeLabel(program: any): string {
    return this.i18n.translateWithParams('PROGRAM_PAGE.' + this.getProgramType(program).toUpperCase(), {});
  }

  getStatusLabel(program: any): string {
    const status = String(program?.status ?? '').toUpperCase();
    return ['ACTIVE', 'INACTIVE', 'COMPLETED'].includes(status)
      ? this.i18n.translateWithParams('PROGRAM_PAGE.STATUS.' + status, {})
      : '';
  }

  getDateRange(program: any): string {
    const start = parseProgramDate(program?.start_date);
    const end = parseProgramDate(program?.end_date);
    if (!start && !end) {
      return '';
    }

    const thisYear = new Date().getFullYear();
    const format = (date: Date) => this.i18n.formatDate(date, date.getFullYear() === thisYear
      ? { day: 'numeric', month: 'short' }
      : { day: 'numeric', month: 'short', year: 'numeric' });
    return [start, end].filter((date): date is Date => !!date).map(format).join(' – ');
  }

  hasRowActions(program: any): boolean {
    return this.canViewSubscriptions(program) || this.canEditProgram(program) || this.canDeleteProgram(program);
  }

  toggleMenu(program: any, event: Event): void {
    event.stopPropagation();
    const id = this.getProgramId(program);
    this.openMenuId = this.openMenuId === id ? null : id;
  }

  runMenuAction(action: 'subscriptions' | 'edit' | 'delete', program: any): void {
    this.openMenuId = null;
    if (action === 'subscriptions') {
      this.viewSubscriptions(program);
    } else if (action === 'edit') {
      this.editProgram(program);
    } else {
      this.deleteProgram(program);
    }
  }

  // The menu button stops propagation, so any other click closes the open menu.
  @HostListener('document:click')
  onDocumentClick(): void {
    this.openMenuId = null;
  }

  @HostListener('document:keydown.escape')
  onEscape(): void {
    this.openMenuId = null;
  }

  get canEditSelectedProgram(): boolean {
    return this.canEditProgram(this.selectedProgram);
  }

  get filteredPrograms(): any[] {
    return this.programs.filter((program) => this.activeTab === 'active'
      ? this.isActiveProgram(program)
      : this.isMyProgram(program));
  }

  get isSuperAdmin(): boolean {
    const userInfo = this.localStorageService.getItem<any>('userInfo');
    return Number(userInfo?.customerTypeId ?? userInfo?.id_customer_type ?? 0) === 1;
  }

  loadPrograms(programId?: string | null): void {
    this.loading = true;
    this.error = '';
    this.selectedProgram = null;
    this.createMode = false;

    const request$ = this.ramadanService.programList();

    request$.subscribe({
      next: (response) => {
        this.programs = Array.isArray(response) ? response : [];
        this.loading = false;

        if (programId) {
          this.selectedProgram = this.findProgram(programId);
          if (!this.selectedProgram) {
            this.error = this.i18n.translateWithParams('PROGRAM_PAGE.DETAILS_UNAVAILABLE', {});
            return;
          }

          this.patchEditForm(this.selectedProgram);
          this.loadProgramDetails(programId);

          if (this.route.snapshot.queryParamMap.get('edit') === '1') {
            this.enableEdit();
          }

          const subscribeId = this.route.snapshot.queryParamMap.get('subscribe');
          if (subscribeId === programId && !this.selectedProgram?.entrolled && this.isLoggedIn && this.canChangeSubscription(this.selectedProgram)) {
            this.toggleSubscription(this.selectedProgram);
            this.router.navigate([], { relativeTo: this.route, queryParams: {}, replaceUrl: true });
          }
        }
      },
      error: () => {
        this.error = this.i18n.translateWithParams('PROGRAM_PAGE.LOAD_ERROR', {});
        this.loading = false;
      }
    });
  }

  openDetails(program: any): void {
    const id = this.getProgramId(program);
    if (!id) {
      return;
    }

    this.router.navigate(['/programs', id]);
  }

  backToList(): void {
    this.createMode = false;
    this.editMode = false;
    this.selectedProgram = null;
    this.router.navigate(['/programs']);
  }

  startCreate(): void {
    if (!this.isLoggedIn) {
      this.router.navigate(['/login']);
      return;
    }

    this.error = '';
    this.selectedProgram = null;
    this.createMode = true;
    this.detailMode = true;
    this.editMode = true;
    this.resetEditForm();
    this.areaChoice = null;
  }

  setActiveTab(tab: 'active' | 'mine'): void {
    this.activeTab = tab;
  }

  viewSubscriptions(program: any): void {
    const id = this.getProgramId(program);
    if (!id || !this.canViewSubscriptions(program)) {
      return;
    }

    this.router.navigate(['/subscription', id]);
  }

  canViewSubscriptions(program: any): boolean {
    return program?.canViewSubscriptions === true || program?.can_view_subscriptions === true;
  }

  toggleSubscription(program: any): void {
    const id = this.getProgramId(program);
    if (!id) {
      return;
    }

    if (!this.canChangeSubscription(program)) {
      this.notify.warning(this.i18n.translateWithParams('PROGRAM_PAGE.CLOSED_CHANGES', {}));
      return;
    }

    if (!this.isLoggedIn) {
      this.router.navigate(['/login'], {
        queryParams: { returnUrl: `/programs/${id}?subscribe=${id}` }
      });
      return;
    }

    this.ramadanService.programEnrollment(Number(id)).subscribe({
      next: (response) => {
        program.entrolled = Number(response?.entrolled ?? (program.entrolled ? 0 : 1));
        program.is_subscribed = !!program.entrolled;
        program.enrolment_status = response?.enrolment_status ?? null;
        program.viewer_role = program.entrolled ? (program.viewer_role ?? 'subscriber') : (program.viewer_role === 'subscriber' ? null : program.viewer_role);
        if (response?.subscription_count !== undefined) {
          program.subscription_count = response.subscription_count;
        }
        if (program === this.selectedProgram) {
          // New object so the console below reloads for the new role.
          this.selectedProgram = { ...program };
        }
        if (response?.enrolment_status === 'waitlisted') {
          this.notify.info(this.i18n.translateWithParams('PROGRAM_PAGE.WAITLIST_NOTE', {}));
        }
      },
      error: (error) => {
        if (error?.status === 401) {
          this.router.navigate(['/login'], {
            queryParams: { returnUrl: `/programs/${id}?subscribe=${id}` }
          });
          return;
        }
        if (error?.error?.code === 'gender_required') {
          this.notify.warning(this.i18n.translateWithParams('PROGRAM_PAGE.GENDER_FIRST', {}));
          void this.router.navigate(['/profile']);
          return;
        }
        this.notify.error(error?.error?.error || this.i18n.translateWithParams('PROGRAM_PAGE.SUBSCRIPTION_ERROR', {}));
      }
    });
  }

  /** NF-012: "Admin" / "Volunteer" chip for the program team. */
  viewerRoleKey(program: any): string {
    const role = program?.viewer_role;
    return role === 'admin' || role === 'volunteer' ? 'PROGRAM_CONSOLE.ROLE.' + role.toUpperCase() : '';
  }

  openToKey(program: any): string {
    const openTo = program?.open_to;
    return openTo === 'm' || openTo === 'f' ? 'PROGRAM_PAGE.OPEN_TO.' + openTo.toUpperCase() : '';
  }

  canChangeSubscription(program: any): boolean {
    return !!program && !this.isExpiredProgram(program);
  }

  canEditProgram(program: any): boolean {
    if (!program) {
      return false;
    }

    if (program.canEdit === true || program.can_edit === true) {
      return true;
    }

    const userInfo = this.localStorageService.getItem<any>('userInfo');
    const currentUserId = String(userInfo?.id ?? userInfo?.id_customer ?? userInfo?.customer_id ?? '');
    const ownerId = String(program?.created_by ?? program?.id_customer ?? '');
    return !!currentUserId && !!ownerId && currentUserId === ownerId;
  }

  canDeleteProgram(program: any): boolean {
    if (!program || !this.isLoggedIn) {
      return false;
    }

    if (program?.canDelete === true || program?.can_delete === true) {
      return true;
    }

    return this.isSuperAdmin || (this.canEditProgram(program) && !this.isExpiredProgram(program));
  }

  isExpiredProgram(program: any): boolean {
    return isProgramExpired(program);
  }

  getProgramRegistrationUrl(program: any): string {
    const code = String(program?.code ?? '').trim();
    const id = this.getProgramId(program);
    const returnUrl = id ? `/programs/${id}?subscribe=${id}` : '/programs';
    const tree = this.router.createUrlTree(['/register'], {
      queryParams: {
        registrationCode: code || undefined,
        returnUrl
      }
    });
    // CR-024 (PRG-R21): always the public site, also when the QR is made inside the app.
    return `${SITE_URL}${this.router.serializeUrl(tree)}`;
  }

  /** CR-024: the QR card image (made on the device), cached per program name / code / dates. */
  qrImage(program: any): string | null {
    const card = { url: this.getProgramRegistrationUrl(program), name: String(program?.name ?? ''), dates: this.getDateRange(program) };
    const key = JSON.stringify(card);
    if (key !== this.qrKey) {
      this.qrKey = key;
      this.qrDataUrl = null;
      this.programQr.renderCard(card)
        .then((dataUrl) => { if (this.qrKey === key) { this.qrDataUrl = dataUrl; } })
        .catch(() => { this.qrDataUrl = null; });
    }
    return this.qrDataUrl;
  }

  async downloadQr(program: any): Promise<void> {
    const dataUrl = this.qrImage(program);
    if (!dataUrl) {
      return;
    }
    try {
      const savedTo = await this.programQr.download(dataUrl, this.programQr.fileName(program?.name, program?.code));
      if (savedTo) {
        this.notify.success(this.i18n.translateWithParams('PROGRAM_PAGE.QR_SAVED', { path: savedTo }));
      }
    } catch {
      this.notify.error(this.i18n.translateWithParams('PROGRAM_PAGE.QR_SAVE_ERROR', {}));
    }
  }

  async shareQr(program: any): Promise<void> {
    const dataUrl = this.qrImage(program);
    if (!dataUrl) {
      return;
    }
    const name = String(program?.name ?? '');
    await this.programQr.share(dataUrl, this.programQr.fileName(name, program?.code), name,
      `${this.i18n.translateWithParams('PROGRAM_PAGE.QR_SHARE_TEXT', { name })}\n${this.getProgramRegistrationUrl(program)}`);
  }

  editProgram(program: any): void {
    const id = this.getProgramId(program);
    if (!id || !this.canEditProgram(program)) {
      return;
    }

    // Edit mode starts once the program has loaded (see loadPrograms).
    void this.router.navigate(['/programs', id], { queryParams: { edit: 1 } });
  }

  deleteProgram(program: any): void {
    const id = this.getProgramId(program);
    if (!id) {
      return;
    }

    if (!this.canDeleteProgram(program)) {
      this.notify.warning(this.i18n.translateWithParams('PROGRAM_PAGE.DELETE_PERMISSION', {}));
      return;
    }

    const name = program?.name || this.i18n.translateWithParams('PROGRAM_PAGE.THIS_PROGRAM', {});
    if (!window.confirm(this.i18n.translateWithParams('PROGRAM_PAGE.DELETE_CONFIRM', { name }))) {
      return;
    }

    this.loading = true;
    this.ramadanService.deleteProgram(id).subscribe({
      next: () => {
        this.loading = false;
        this.programs = this.programs.filter(item => this.getProgramId(item) !== id);
        if (this.detailMode) {
          this.router.navigate(['/programs']);
        }
      },
      error: (error) => {
        this.loading = false;
        this.notify.error(error?.error?.error || this.i18n.translateWithParams('PROGRAM_PAGE.DELETE_ERROR', {}));
      }
    });
  }

  enableEdit(): void {
    if (!this.canEditSelectedProgram || !this.selectedProgram) {
      return;
    }

    this.patchEditForm(this.selectedProgram);
    this.areaChoice = null;
    this.editMode = true;
  }

  cancelEdit(): void {
    if (this.createMode) {
      this.backToList();
      return;
    }

    this.editMode = false;
    this.patchEditForm(this.selectedProgram);
  }

  saveProgram(): void {
    if (this.saving) {
      return;
    }

    const validationMessage = this.validateProgramForm();
    if (validationMessage) {
      this.notify.warning(validationMessage);
      return;
    }

    const selectedProgramId = this.getProgramId(this.selectedProgram);

    const payload = {
      ...this.editForm,
      id: selectedProgramId || undefined,
      ...(this.areaChoice
        ? {
          id_halqa: this.areaChoice.id_halqa || undefined,
          area_name: this.areaChoice.id_halqa ? undefined : this.areaChoice.area_name,
          id_city: this.areaChoice.id_city || undefined,
          area_lat: this.areaChoice.area_lat ?? undefined,
          area_lng: this.areaChoice.area_lng ?? undefined
        }
        : { id_halqa: Number(this.editForm.id_halqa || this.selectedProgram?.id_halqa || 0) }),
      registration_allowed: this.editForm.registration_allowed ? 1 : 0,
      waitlist_enabled: this.editForm.waitlist_enabled ? 1 : 0,
      max_participants: Number(this.editForm.max_participants || 100),
      radius_km: Math.min(100, Math.max(1, Number(this.editForm.radius_km || 10)))
    };

    this.saving = true;
    this.ramadanService.saveProgram(payload).subscribe({
      next: (response) => {
        this.saving = false;
        const savedProgram = {
          ...this.selectedProgram,
          ...response,
          canEdit: true,
          can_edit: true,
          canDelete: !this.isExpiredProgram(response),
          can_delete: !this.isExpiredProgram(response)
        };

        const id = this.getProgramId(savedProgram);

        if (this.createMode) {
          this.createMode = false;
          this.editMode = false;
          this.router.navigate(['/programs', id || String(response?.id ?? '')]);
          return;
        }

        this.editMode = false;
        this.notify.success(this.i18n.translateWithParams('PROGRAM_PAGE.UPDATED', {}));
        this.selectedProgram = savedProgram;
        this.programs = this.programs.map(program => this.getProgramId(program) === id ? this.selectedProgram : program);
        this.patchEditForm(this.selectedProgram);
      },
      error: (error) => {
        this.saving = false;
        this.notify.error(this.extractApiError(error) || this.i18n.translateWithParams('PROGRAM_PAGE.SAVE_ERROR', {}));
      }
    });
  }

  private loadProgramDetails(programId: string): void {
    this.ramadanService.programDetails(programId).subscribe({
      next: (response) => {
        const programDetails = response?.program ?? null;
        if (!programDetails) {
          return;
        }

        this.selectedProgram = {
          ...this.selectedProgram,
          ...programDetails,
          entrolled: this.selectedProgram?.entrolled || programDetails?.entrolled ? 1 : 0,
          is_subscribed: !!(this.selectedProgram?.entrolled || programDetails?.is_subscribed),
          canEdit: programDetails?.canEdit || programDetails?.can_edit,
          can_edit: programDetails?.canEdit || programDetails?.can_edit,
          canDelete: programDetails?.canDelete || programDetails?.can_delete,
          can_delete: programDetails?.canDelete || programDetails?.can_delete
        };
        this.patchEditForm(this.selectedProgram);
      }
    });
  }

  private findProgram(programId: string): any {
    return this.programs.find(program => this.getProgramId(program) === programId) ?? null;
  }

  getProgramId(program: any): string {
    return getProgramId(program);
  }

  private patchEditForm(program: any): void {
    this.editForm = {
      name: program?.name ?? '',
      code: program?.code ?? '',
      start_date: program?.start_date ?? '',
      end_date: program?.end_date ?? '',
      contact_number: program?.contact_number ?? '',
      email: program?.email ?? '',
      whatsapp_group_url: program?.whatsapp_group_url ?? '',
      description: program?.description ?? '',
      status: program?.status ?? 'active',
      program_type: program?.program_type ?? 'general',
      registration_allowed: !!Number(program?.registration_allowed ?? 1),
      max_participants: Number(program?.max_participants ?? 100),
      waitlist_enabled: !!Number(program?.waitlist_enabled ?? 1),
      id_halqa: String(program?.id_halqa ?? ''),
      radius_km: Number(program?.radius_km ?? 10),
      open_to: program?.open_to ?? 'both'
    };
  }

  private resetEditForm(): void {
    this.editForm = {
      name: '',
      code: '',
      start_date: '',
      end_date: '',
      contact_number: '',
      email: '',
      whatsapp_group_url: '',
      description: '',
      status: 'active',
      program_type: 'general',
      registration_allowed: true,
      max_participants: 100,
      waitlist_enabled: true,
      id_halqa: '',
      radius_km: 10,
      open_to: 'both'
    };
  }

  private validateProgramForm(): string {
    if (!this.editForm.name.trim()) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.PROGRAM_NAME_REQUIRED', {});
    }

    if (!this.editForm.code.trim()) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.PROGRAM_CODE_REQUIRED', {});
    }

    if (this.areaChoice ? !this.areaChoice.valid : !this.editForm.id_halqa) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.AREA_REQUIRED', {});
    }

    if (!this.editForm.start_date) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.START_DATE_REQUIRED', {});
    }

    if (!this.editForm.end_date) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.END_DATE_REQUIRED', {});
    }

    if (this.editForm.end_date < this.editForm.start_date) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.END_DATE_AFTER_START', {});
    }

    const whatsapp = String(this.editForm.whatsapp_group_url ?? '').trim();
    if (whatsapp && !WHATSAPP_PATTERN.test(whatsapp)) {
      return this.i18n.translateWithParams('PROGRAM_PAGE.FORM.WHATSAPP_INVALID', {});
    }

    return '';
  }

  private extractApiError(error: any): string {
    const errorPayload = error?.error;

    if (typeof errorPayload?.error === 'string' && errorPayload.error.trim()) {
      return errorPayload.error;
    }

    if (errorPayload && typeof errorPayload === 'object') {
      const firstMessage = Object.values(errorPayload)
        .flatMap((value: any) => Array.isArray(value) ? value : [value])
        .find((value: any) => typeof value === 'string' && value.trim());

      if (typeof firstMessage === 'string') {
        return firstMessage;
      }
    }

    return '';
  }

  private isActiveProgram(program: any): boolean {
    return isProgramActive(program);
  }

  private isMyProgram(program: any): boolean {
    if (!this.isLoggedIn) {
      return false;
    }

    return program?.is_mine === true || !!program?.entrolled || this.canEditProgram(program);
  }

}
