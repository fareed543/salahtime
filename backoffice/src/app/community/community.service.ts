import { HttpClient, HttpHeaders, HttpParams } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from 'src/environment/environment';
import { LocalStorageService } from '../services/local-storage.service';

export interface PageResponse<T> {
  items: T[];
  summary: Record<string, number>;
  pagination: { page: number; perPage: number; total: number; totalPages: number };
}

export type MasjidStatus = 'active' | 'inactive' | 'pending';

export type MasjidMadhab = 'hanafi' | 'shafi';

export const MASJID_MADHABS: Array<{ value: MasjidMadhab; label: string }> = [
  { value: 'hanafi', label: 'Hanafi' },
  { value: 'shafi', label: "Shafi'i" }
];

export function madhabLabel(madhab: MasjidMadhab | null | undefined): string {
  return MASJID_MADHABS.find((option) => option.value === madhab)?.label ?? 'Not set';
}

export function madhabBadgeClass(madhab: MasjidMadhab | null | undefined): string {
  return madhab === 'hanafi' ? 'bg-label-success' : madhab === 'shafi' ? 'bg-label-info' : 'bg-label-secondary';
}

/* NF-016 member export */
export type MemberProfession = 'employed' | 'self_employed' | 'student' | 'not_working' | 'retired' | 'not_set';

export const MEMBER_PROFESSIONS: Array<{ value: MemberProfession; label: string }> = [
  { value: 'employed', label: 'Employed' },
  { value: 'self_employed', label: 'Self-employed' },
  { value: 'student', label: 'Student' },
  { value: 'not_working', label: 'Not working' },
  { value: 'retired', label: 'Retired' },
  { value: 'not_set', label: 'Not set' }
];

export interface MemberExportFilters {
  masjidIds: number[];
  genders: Array<'m' | 'f'>;
  professions: MemberProfession[];
}

export interface MemberExportMasjidOption {
  id: number;
  name: string;
  area: string;
  city: string;
  members: number;
}

export interface MemberExportMember {
  name: string;
  gender: 'm' | 'f' | '';
  phone: string;
  profession: MemberProfession;
  occupation: string;
}

export interface MemberExportResult {
  generatedAt: string;
  total: number;
  masjids: Array<{ id: number; name: string; area: string; city: string; members: MemberExportMember[] }>;
}

export interface MasjidRow {
  id: number;
  status: MasjidStatus;
  name: string;
  area: string;
  city: string;
  state: string;
  pincode: string;
  isActive: boolean;
  ownerName: string;
  timingsCount: number;
  madhab: MasjidMadhab | null;
  imagesCount: number;
  /** First gallery photo, for the card view; null when there are none (older APIs omit it). */
  coverImageUrl?: string | null;
  updatedAt: string | null;
}

export interface MasjidTimingItem {
  salah: string;
  azan: string;
  jamat: string;
}

export interface MasjidCommitteeItem {
  name: string;
  role: string;
  phone: string;
}

/** Gallery photo; the server stores a 1280x720 crop plus a 480x270 thumbnail. */
export interface MasjidImage {
  id: number;
  url: string;
  thumbUrl: string;
  width: number;
  height: number;
  sizeBytes: number;
  sortOrder: number;
}

/** Draft read from a timing-board photo; nothing is saved until the form is saved with timingCaptureUrl. */
export interface MasjidTimingCapture {
  imageUrl: string;
  timings: MasjidTimingItem[];
  notes: string;
  readError: string | null;
}

export type MasjidTimingSource = 'manual' | 'capture' | 'restore' | 'admin' | 'initial';

export interface MasjidTimingVersion {
  id: number;
  versionNo: number;
  source: MasjidTimingSource;
  imageUrl: string | null;
  restoredFrom: number | null;
  createdBy: string | null;
  createdAt: string;
  isCurrent: boolean;
  timings: MasjidTimingItem[];
}

/** PUT payload: madhab '' clears it; timingCaptureUrl marks timings that came from a board photo; coordinates go as text (null clears). */
export type MasjidSavePayload = Partial<Omit<MasjidDetail, 'madhab' | 'contacts' | 'latitude' | 'longitude'>> & Partial<MasjidContactFields> & {
  madhab?: MasjidMadhab | '';
  timingCaptureUrl?: string;
  latitude?: string | null;
  longitude?: string | null;
};

/** ST-00013: WhatsApp group, Google Maps link, Imam and Muazzin. Saved flat, returned under contacts. */
export interface MasjidContactFields {
  whatsappGroupUrl: string | null;
  mapUrl: string | null;
  imamName: string | null;
  imamPhone: string | null;
  muazzinName: string | null;
  muazzinPhone: string | null;
}

/** Same rules as api/models/MasjidDetail.php. */
export const MASJID_LINK_PATTERNS = {
  whatsapp: /^https:\/\/(chat\.whatsapp\.com|wa\.me|(www\.)?whatsapp\.com)\/\S+$/i,
  map: /^https:\/\/((www\.)?google\.[a-z.]{2,6}\/maps|maps\.google\.[a-z.]{2,6}|maps\.app\.goo\.gl|goo\.gl\/maps)(\/|\?)\S*$/i,
  phone: /^\+?[0-9][0-9 ()-]{5,24}$/
};

export interface MasjidDetail {
  id: number;
  status: MasjidStatus;
  name: string;
  address: string;
  area: string;
  city: string;
  state: string;
  pincode: string;
  country: string;
  /** Map pin used by "near me"; null when not set (older APIs omit it). */
  latitude?: number | null;
  longitude?: number | null;
  isActive: boolean;
  idHalqa: number | null;
  ownerName: string;
  email: string;
  contact: string;
  location: string;
  /** Older APIs omit it. */
  contacts?: MasjidContactFields;
  facilities: Record<string, boolean>;
  timings: MasjidTimingItem[];
  committee: MasjidCommitteeItem[];
  madhab: MasjidMadhab | null;
  /** Owner-set colours of the masjid's display screens (set in the app; read-only here). */
  displayColors?: { bg: string; card: string; accent: string } | null;
  images: MasjidImage[];
  maxImages: number;
  timingVersion: number | null;
  createdAt: string | null;
  updatedAt: string | null;
}

export type ProgramState = 'active' | 'ended' | 'inactive';

export interface ProgramRow {
  id: number;
  name: string;
  code: string;
  programType: 'general' | 'sehri' | 'iftar';
  status: string;
  state: ProgramState;
  startDate: string;
  endDate: string;
  ownerName: string;
  halqaName: string;
  memberCount: number;
  packetRecordCount: number;
}

export interface ProgramDetail extends Omit<ProgramRow, 'halqaName' | 'memberCount'> {
  idHalqa: number;
  contactNumber: string;
  email: string;
  /** CR-024: optional WhatsApp group link. */
  whatsappGroupUrl: string;
  description: string;
  registrationAllowed: boolean;
  waitlistEnabled: boolean;
  maxParticipants: number;
  members: { organizers: number; volunteers: number; subscribers: number };
  createdAt: string | null;
}

export interface OptionItem {
  id: number;
  name: string;
}

/** CR-024: one person in a program (role 1 admin, 2 volunteer, 3 subscriber). */
export interface ProgramMember {
  id: number;
  name: string;
  phone: string;
  gender: string;
  role: 1 | 2 | 3;
  status: 'enrolled' | 'waitlisted';
  addedAt: string | null;
}

export interface ProgramMembersResponse {
  items: ProgramMember[];
  counts: { total: number; admins: number; volunteers: number; subscribers: number; waitlisted: number };
  seatsLeft: number | null;
}

export interface ProgramMemberAddPayload {
  phone: string;
  firstname?: string;
  lastname?: string;
  gender?: string;
  force?: boolean;
}

/** Back office API for masjid and program management (admin-masjid/* and admin-program/*). */
@Injectable({ providedIn: 'root' })
export class CommunityService {

  constructor(
    private readonly http: HttpClient,
    private readonly localStorageService: LocalStorageService
  ) {}

  listMasjids(filters: Record<string, string | number>): Observable<PageResponse<MasjidRow>> {
    return this.http.get<PageResponse<MasjidRow>>(`${environment.apiUrl}admin-masjid/masjids`, this.options(filters))
      .pipe(map((response) => this.normalizePage(response)));
  }

  masjid(id: number): Observable<MasjidDetail> {
    return this.http.get<MasjidDetail>(`${environment.apiUrl}admin-masjid/masjid/${id}`, this.options());
  }

  saveMasjid(id: number, payload: MasjidSavePayload): Observable<{ message: string; item: MasjidDetail }> {
    return this.http.put<{ message: string; item: MasjidDetail }>(`${environment.apiUrl}admin-masjid/masjid/${id}`, payload, this.options());
  }

  /** Reads timings from a board photo (slow: an AI reads the image). Returns a draft only. */
  captureMasjidTimings(id: number, image: Blob): Observable<MasjidTimingCapture> {
    return this.http.post<MasjidTimingCapture>(`${environment.apiUrl}admin-masjid/masjid-timing-capture/${id}`, this.imageForm(image, 'board.jpg'), this.options());
  }

  masjidTimingVersions(id: number): Observable<MasjidTimingVersion[]> {
    return this.http.get<{ versions: MasjidTimingVersion[] }>(`${environment.apiUrl}admin-masjid/masjid-timing-versions/${id}`, this.options())
      .pipe(map((response) => response?.versions ?? []));
  }

  /** Restoring is saved as a new version, so it can itself be undone. */
  restoreMasjidTimings(id: number, versionId: number): Observable<{ message: string; item: MasjidDetail }> {
    return this.http.post<{ message: string; item: MasjidDetail }>(`${environment.apiUrl}admin-masjid/masjid-timing-restore/${id}`, { versionId }, this.options());
  }

  uploadMasjidImage(id: number, image: Blob): Observable<MasjidImage> {
    return this.http.post<MasjidImage>(`${environment.apiUrl}admin-masjid/masjid-images/${id}`, this.imageForm(image, 'photo.jpg'), this.options());
  }

  deleteMasjidImage(imageId: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${environment.apiUrl}admin-masjid/masjid-image/${imageId}`, this.options());
  }

  /** Approves a pending masjid, otherwise toggles active/inactive. */
  toggleMasjidStatus(id: number): Observable<{ message: string; status: MasjidStatus; isActive: boolean }> {
    return this.http.patch<{ message: string; status: MasjidStatus; isActive: boolean }>(`${environment.apiUrl}admin-masjid/masjid-status/${id}`, {}, this.options());
  }

  deleteMasjid(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${environment.apiUrl}admin-masjid/masjid/${id}`, this.options());
  }

  listPrograms(filters: Record<string, string | number>): Observable<PageResponse<ProgramRow>> {
    return this.http.get<PageResponse<ProgramRow>>(`${environment.apiUrl}admin-program/programs`, this.options(filters))
      .pipe(map((response) => this.normalizePage(response)));
  }

  program(id: number): Observable<ProgramDetail> {
    return this.http.get<ProgramDetail>(`${environment.apiUrl}admin-program/program/${id}`, this.options());
  }

  saveProgram(id: number, payload: Partial<ProgramDetail>): Observable<{ message: string; item: ProgramDetail }> {
    return this.http.put<{ message: string; item: ProgramDetail }>(`${environment.apiUrl}admin-program/program/${id}`, payload, this.options());
  }

  /** CR-024: members with search (name / mobile), role and gender filters. */
  programMembers(id: number, filters: Record<string, string | number>): Observable<ProgramMembersResponse> {
    return this.http.get<ProgramMembersResponse>(`${environment.apiUrl}admin-program/program-members/${id}`, this.options(filters));
  }

  addProgramMember(id: number, payload: ProgramMemberAddPayload): Observable<{ message: string; status: string; created: boolean }> {
    return this.http.post<{ message: string; status: string; created: boolean }>(`${environment.apiUrl}admin-program/program-member-add/${id}`, payload, this.options());
  }

  /** role: 2 volunteer, 3 subscriber, 0 remove. */
  setProgramMemberRole(id: number, idCustomer: number, role: 0 | 2 | 3): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${environment.apiUrl}admin-program/program-member-role/${id}`, { idCustomer, role }, this.options());
  }

  deleteProgram(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${environment.apiUrl}admin-program/program/${id}`, this.options());
  }

  halqaOptions(): Observable<OptionItem[]> {
    return this.http.get<OptionItem[]>(`${environment.apiUrl}admin-program/halqa-options`, this.options());
  }

  /** NF-016: masjids that have members, for the export dialog. */
  memberExportOptions(): Observable<MemberExportMasjidOption[]> {
    return this.http.get<MemberExportMasjidOption[]>(`${environment.apiUrl}admin-program/member-export-options`, this.options());
  }

  memberExportCount(filters: MemberExportFilters): Observable<{ total: number; masjidCount: number }> {
    return this.http.post<{ total: number; masjidCount: number }>(`${environment.apiUrl}admin-program/member-export`, { ...filters, countOnly: true }, this.options());
  }

  memberExport(filters: MemberExportFilters): Observable<MemberExportResult> {
    return this.http.post<MemberExportResult>(`${environment.apiUrl}admin-program/member-export`, filters, this.options());
  }

  private options(filters: Record<string, string | number> = {}): { headers: HttpHeaders; params: HttpParams } {
    let params = new HttpParams();
    Object.entries(filters).forEach(([key, value]) => {
      if (value !== null && value !== undefined && value !== '') {
        params = params.set(key, String(value));
      }
    });

    const token = this.localStorageService.getItem<string>('accessToken');
    return { headers: new HttpHeaders({ Authorization: `Bearer ${token ?? ''}` }), params };
  }

  // No Content-Type header: the browser sets multipart/form-data with its boundary.
  private imageForm(image: Blob, fileName: string): FormData {
    const body = new FormData();
    body.append('image', image, image instanceof File ? image.name : fileName);
    return body;
  }

  private normalizePage<T>(response: PageResponse<T>): PageResponse<T> {
    return {
      items: response?.items ?? [],
      summary: response?.summary ?? {},
      pagination: {
        page: response?.pagination?.page ?? 1,
        perPage: response?.pagination?.perPage ?? 10,
        total: response?.pagination?.total ?? response?.items?.length ?? 0,
        totalPages: Math.max(response?.pagination?.totalPages ?? 1, 1)
      }
    };
  }
}
