import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { apiCsrfInterceptor, ApiCsrf } from './api-csrf.interceptor';

describe('CSRF entre www y api', () => {
  let http: HttpClient;
  let requests: HttpTestingController;
  const api = 'https://api.ensenada.gov.ar/api';
  const token = `v1.${Math.floor(Date.now()/1000)+1200}.${'a'.repeat(64)}.${'b'.repeat(64)}.${'c'.repeat(64)}`;
  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(withInterceptors([apiCsrfInterceptor])), provideHttpClientTesting()] });
    http = TestBed.inject(HttpClient); requests = TestBed.inject(HttpTestingController);
  });
  afterEach(() => requests.verify());
  it('obtiene nonce con credenciales y protege JSON y multipart', () => {
    http.post(`${api}/auth/login`, {}).subscribe();
    const csrf = requests.expectOne(`${api}/auth/csrf`);
    expect(csrf.request.withCredentials).toBe(true);
    csrf.flush({ csrfToken: token });
    const login = requests.expectOne(`${api}/auth/login`);
    expect(login.request.headers.get('X-CSRF-TOKEN')).toBe(token);
    expect(login.request.withCredentials).toBe(true);
    login.flush({});
    http.post(`${api}/admin/archivos/noticias`, new FormData()).subscribe();
    const upload = requests.expectOne(`${api}/admin/archivos/noticias`);
    expect(upload.request.headers.get('X-CSRF-TOKEN')).toBe(token);
    expect(upload.request.headers.has('Content-Type')).toBe(false);
    upload.flush({});
  });
  it('no transmite el token a otros hosts ni lo necesita para GET', () => {
    for (const url of ['https://api.ensenada.gov.ar.evil.test/api/auth/login', '/api/auth/login']) {
      http.post(url, {}).subscribe();
      const request = requests.expectOne(url);
      expect(request.request.headers.has('X-CSRF-TOKEN')).toBe(false); request.flush({});
    }
    http.get(`${api}/noticias`).subscribe(); requests.expectOne(`${api}/noticias`).flush([]);
  });
  it('renueva después del cambio de sesión sin repetir escrituras', () => {
    http.post(`${api}/auth/login`, {}).subscribe(); requests.expectOne(`${api}/auth/csrf`).flush({csrfToken: token});
    requests.expectOne(`${api}/auth/login`).flush({});
    TestBed.inject(ApiCsrf).clear();
    http.delete(`${api}/admin/noticias/1`).subscribe({error:()=>undefined});
    requests.expectOne(`${api}/auth/csrf`).flush({csrfToken: token});
    requests.expectOne(`${api}/admin/noticias/1`).flush({}, {status:403,statusText:'Forbidden'});
    requests.expectNone(`${api}/admin/noticias/1`);
  });
});
