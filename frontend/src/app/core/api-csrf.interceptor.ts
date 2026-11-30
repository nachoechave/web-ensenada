import { HttpBackend, HttpClient, HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, finalize, map, of, shareReplay, switchMap, tap, catchError, throwError } from 'rxjs';

const API = 'https://api.ensenada.gov.ar';

@Injectable({ providedIn: 'root' })
export class ApiCsrf {
  private readonly http = new HttpClient(inject(HttpBackend));
  private token?: string;
  private pending?: Observable<string>;

  clear(): void { this.token = undefined; }

  get(): Observable<string> {
    const expires = Number(this.token?.split('.')[1] ?? 0);
    if (this.token && expires > Date.now() / 1000 + 15) return of(this.token);
    if (!this.pending) {
      this.pending = this.http.get<{ csrfToken: string }>(`${API}/api/auth/csrf`, {
        withCredentials: true, transferCache: false,
      }).pipe(
        map((body) => {
          if (!/^v1\.\d{10}\.[a-f0-9]{64}\.[a-f0-9]{64}\.[a-f0-9]{64}$/.test(body.csrfToken)) {
            throw new Error('No se pudo verificar la protección de la sesión.');
          }
          return body.csrfToken;
        }),
        tap((token) => { this.token = token; }),
        finalize(() => { this.pending = undefined; }),
        shareReplay({ bufferSize: 1, refCount: false }),
      );
    }
    return this.pending;
  }
}

export const apiCsrfInterceptor: HttpInterceptorFn = (request, next) => {
  let url: URL;
  try { url = new URL(request.url); } catch { return next(request); }
  if (url.origin !== API || !url.pathname.startsWith('/api/')
      || ['GET', 'HEAD', 'OPTIONS'].includes(request.method)) return next(request);
  const csrf = inject(ApiCsrf);
  return csrf.get().pipe(switchMap((token) => next(request.clone({
    withCredentials: true, setHeaders: { 'X-CSRF-TOKEN': token },
  }))), catchError((error: unknown) => {
    if (error instanceof HttpErrorResponse && [401, 403].includes(error.status)) csrf.clear();
    return throwError(() => error);
  }));
};
