import { Injectable } from '@angular/core';
import { HttpClient, HttpContext } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from 'src/environments/environment';
import { SKIP_LOGIN_REDIRECT } from './auth.interceptor';
import { MasjidImage, MasjidTimingCapture, MasjidTimingVersion } from '../models/masjid.model';

@Injectable({
  providedIn: 'root'
})
export class RamadanApiService {
  constructor(private http: HttpClient) {}

  // background: true for passive loads (Home card) that must not redirect to login on 401.
  programList(options: { background?: boolean } = {}): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-program/program-list`, {
      context: new HttpContext().set(SKIP_LOGIN_REDIRECT, !!options.background)
    });
  }

  getAllProgramsList(pincode: string): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-program/all-programs-list?pincode=${pincode}`);
  }

  programEnrollment(programId: number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/program-enrollment`, {
      id_program: programId
    });
  }

  programDetails(id: string | number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/program-details`, { id });
  }

  saveProgram(payload: any): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/save-program`, payload);
  }

  deleteProgram(id: string | number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/delete-program`, { id });
  }

  halqaList(): Observable<any> {
    return this.http.get(`${environment.apiUrl}halqa/area-list`);
  }

  /**
   * With `near`, only masjids within `radiusKm` of that point, nearest first (each with distanceKm).
   * With `ids`, only those masjids (favorites), wherever they are.
   */
  masjidList(options: { background?: boolean; near?: { lat: number; lng: number; radiusKm: number }; ids?: Array<string | number> } = {}): Observable<any> {
    const near = options.near;
    const params: Record<string, string> = near
      ? { lat: near.lat.toFixed(6), lng: near.lng.toFixed(6), radius: String(near.radiusKm) }
      : {};
    if (options.ids) {
      params['ids'] = options.ids.join(',');
    }
    return this.http.get(`${environment.apiUrl}ramadan-masjid/masjid-list`, {
      context: new HttpContext().set(SKIP_LOGIN_REDIRECT, !!options.background),
      params
    });
  }

  masjidDetails(id: string | number): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-masjid/masjid-details?id=${id}`);
  }

  /** Public page lookup: /masjid/<city>/<slug>. */
  masjidDetailsBySlug(city: string, slug: string): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-masjid/masjid-details`, { params: { city, slug } });
  }

  masjidUsers(masjidId: string | number): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-masjid/masjid-user-list?masjidId=${masjidId}`);
  }

  saveMasjid(payload: any): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-masjid/save-masjid`, payload);
  }

  deleteMasjid(id: string | number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-masjid/delete-masjid`, { id });
  }

  /** Uploads a timing-board photo; returns draft timings to review (nothing is saved yet). */
  captureMasjidTimings(id: string | number, image: Blob): Observable<MasjidTimingCapture> {
    const payload = new FormData();
    payload.append('id', String(id));
    payload.append('image', image, 'timing-board.jpg');
    return this.http.post<MasjidTimingCapture>(`${environment.apiUrl}ramadan-masjid/masjid-timing-capture`, payload);
  }

  /**
   * Saves a masjid's timings; open to any signed-in user on an approved masjid. With a board photo
   * the version is a capture; without one the user typed them (CR-011). Returns the masjid details.
   */
  saveMasjidTimings(id: string | number, timings: any[], timingCaptureUrl?: string | null): Observable<any> {
    const payload = new FormData();
    payload.append('id', String(id));
    payload.append('timings', JSON.stringify(timings));
    if (timingCaptureUrl) {
      payload.append('timingCaptureUrl', timingCaptureUrl);
    }
    return this.http.post(`${environment.apiUrl}ramadan-masjid/save-masjid-timings`, payload);
  }

  masjidTimingVersions(id: string | number): Observable<{ versions: MasjidTimingVersion[] }> {
    return this.http.get<{ versions: MasjidTimingVersion[] }>(`${environment.apiUrl}ramadan-masjid/masjid-timing-versions?id=${id}`);
  }

  /** Returns the masjid details with the restored timings. */
  restoreMasjidTimingVersion(id: string | number, versionId: number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-masjid/masjid-timing-restore`, { id, versionId });
  }

  uploadMasjidImage(id: string | number, image: Blob): Observable<MasjidImage> {
    const payload = new FormData();
    payload.append('id', String(id));
    payload.append('image', image, 'masjid-photo.jpg');
    return this.http.post<MasjidImage>(`${environment.apiUrl}ramadan-masjid/masjid-image-upload`, payload);
  }

  deleteMasjidImage(id: string | number, imageId: number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-masjid/masjid-image-delete`, { id, imageId });
  }

  /* ------------------------------------------------ NF-012 program console */

  /** Active programs open to the viewer with a halqa masjid within the program's range. Works for guests. */
  programsNear(lat: number, lng: number): Observable<{ list: any[] }> {
    return this.http.get<{ list: any[] }>(`${environment.apiUrl}ramadan-program/programs-near`, {
      context: new HttpContext().set(SKIP_LOGIN_REDIRECT, true),
      params: { lat: lat.toFixed(6), lng: lng.toFixed(6) }
    });
  }

  /** Area type-ahead: the nearest city to lat/lng plus areas near the user, or matching q (in idCity). */
  areaSuggest(options: { lat?: number; lng?: number; q?: string; idCity?: number }): Observable<any> {
    const params: Record<string, string> = {};
    if (options.lat !== undefined && options.lng !== undefined) {
      params['lat'] = options.lat.toFixed(6);
      params['lng'] = options.lng.toFixed(6);
    }
    if (options.q) {
      params['q'] = options.q;
    }
    if (options.idCity) {
      params['id_city'] = String(options.idCity);
    }
    return this.http.get(`${environment.apiUrl}halqa/area-suggest`, { params });
  }

  citySearch(q: string): Observable<any> {
    return this.http.get(`${environment.apiUrl}halqa/city-search`, { params: { q } });
  }

  /** Team sees everyone with contact details; a member sees only their own gender. */
  programMembers(programId: string | number, gender?: 'm' | 'f' | ''): Observable<any> {
    const params: Record<string, string> = { id_program: String(programId) };
    if (gender) {
      params['gender'] = gender;
    }
    return this.http.get(`${environment.apiUrl}ramadan-program/program-members`, { params });
  }

  programMemberSearch(programId: string | number, query: string): Observable<{ list: any[] }> {
    return this.http.get<{ list: any[] }>(`${environment.apiUrl}ramadan-program/program-member-search`, {
      params: { id_program: String(programId), query }
    });
  }

  /** role 2 volunteer, 3 subscriber, 0 remove. */
  setProgramMemberRole(programId: string | number, customerId: number, role: 0 | 2 | 3): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/program-member-role`, {
      id_program: Number(programId), id_customer: customerId, role
    });
  }

  addProgramMember(programId: string | number, member: { firstname: string; lastname: string; phone: string; gender: string }): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/program-add-member`, { id_program: Number(programId), ...member });
  }

  programMemberProfile(programId: string | number, customerId: number): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-program/program-member-profile`, {
      params: { id_program: String(programId), id_customer: String(customerId) }
    });
  }

  saveProgramMemberProfile(programId: string | number, customerId: number, profile: Record<string, unknown>): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/save-program-member-profile`, {
      ...profile, id_program: Number(programId), id_customer: customerId
    });
  }

  programPackets(programId: string | number, date: string, gender?: 'm' | 'f' | ''): Observable<any> {
    const params: Record<string, string> = { id_program: String(programId), date };
    if (gender) {
      params['gender'] = gender;
    }
    return this.http.get(`${environment.apiUrl}ramadan-packet/program-packets`, { params });
  }

  savePackets(programId: string | number, date: string, entries: Array<{ id_customer: number; packets: number; token?: number | null }>): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-packet/save-packets`, { id_program: Number(programId), date, entries });
  }

  /* NF-025 packet distribution by QR scan ------------------------------------------------ */

  /** Subscriber: today's pass (QR text), token, packets today, receipt and last 7 collections. */
  programPass(programId: string | number): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-packet/program-pass`, { params: { id_program: String(programId) } });
  }

  /** Team: record today's collection from a scanned pass, or by member id ("Mark collected"). */
  programCollect(programId: string | number, by: { pass: string } | { id_customer: number }): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-packet/program-collect`, { id_program: Number(programId), ...by });
  }

  programDay(programId: string | number): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-packet/program-day`, { params: { id_program: String(programId) } });
  }

  setProgramDay(programId: string | number, packetsPerPerson: number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-packet/program-day`, { id_program: Number(programId), packets_per_person: packetsPerPerson });
  }

  undoCollect(programId: string | number, customerId: number, reason: string, date?: string): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-packet/program-collect-undo`, { id_program: Number(programId), id_customer: customerId, reason, date });
  }

  setMemberToken(programId: string | number, customerId: number, token: number): Observable<any> {
    return this.http.post(`${environment.apiUrl}ramadan-program/program-member-token`, { id_program: Number(programId), id_customer: customerId, token });
  }

  programStats(programId: string | number): Observable<any> {
    return this.http.get(`${environment.apiUrl}ramadan-packet/program-stats`, { params: { id_program: String(programId) } });
  }

  masjidMembers(masjidId: string | number, gender?: 'm' | 'f' | ''): Observable<any> {
    const params: Record<string, string> = { masjidId: String(masjidId) };
    if (gender) {
      params['gender'] = gender;
    }
    return this.http.get(`${environment.apiUrl}ramadan-masjid/masjid-user-list`, { params });
  }

  getSubscribers(programId?: string | number): Observable<any> {
    const url =
      programId && programId !== 'all'
        ? `${environment.apiUrl}ramadan-user/users?programId=${programId}`
        : `${environment.apiUrl}ramadan-user/users`;
    return this.http.get(url);
  }
}
