import { MediaUrl } from '../../../core/media-url.pipe';
import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';

import { Noticia } from '../../../models/noticia.model';
import { ArchivoUploadService } from '../../../services/archivo-upload.service';
import { NoticiasService } from '../../../services/noticias.service';

type NoticiaForm = Omit<Noticia, 'id' | 'slug'>;

@Component({
  selector: 'app-admin-noticia-form',
  imports: [MediaUrl, FormsModule, RouterLink],
  templateUrl: './admin-noticia-form.html',
  styleUrl: './admin-noticia-form.css',
})
export class AdminNoticiaForm {
  private readonly cdr = inject(ChangeDetectorRef);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly noticiasService = inject(NoticiasService);
  private readonly archivoUploadService = inject(ArchivoUploadService);

  noticiaId = Number(this.route.snapshot.paramMap.get('id'));
  esEdicion = !!this.noticiaId;
  imagenPreview = '';
  imagenes: string[] = [];
  subiendoImagen = false;
  errorImagen = '';
  errorGuardado = '';
  guardando = false;
  categorias = ['Obras publicas', 'Cultura', 'Deportes', 'Salud', 'Educacion', 'Institucional'];

  noticia: NoticiaForm = {
    titulo: '',
    bajada: '',
    contenido: '',
    imagen: '',
    categoria: 'Institucional',
    fechaPublicacion: new Date().toISOString().slice(0, 10),
    estado: 'BORRADOR',
    destacada: false,
  };

  constructor() {
    if (this.esEdicion) {
      this.cargarNoticia();
    }
  }

  cargarNoticia(): void {
    this.noticiasService.obtenerAdminPorIdDesdeApi(this.noticiaId).subscribe({
      next: (noticia) => {
        this.cdr.markForCheck();
        this.asignarNoticia(noticia);
      },
      error: () => {
        this.cdr.markForCheck();
        alert('La noticia no existe.');
        this.router.navigate(['/admin/noticias']);
      },
    });
  }

  guardarNoticia(): void {
    if (this.guardando || this.subiendoImagen) return;
    this.errorGuardado = '';
    if (this.noticia.imagen && this.imagenes.length === 0) {
      this.imagenes = [this.noticia.imagen];
    }
    if (!this.noticia.imagen || !this.imagenes.includes(this.noticia.imagen)) {
      this.errorImagen = 'Primero subi o indica una imagen principal.';
      return;
    }

    if (
      ![
        this.noticia.titulo,
        this.noticia.bajada,
        this.noticia.contenido,
        this.noticia.categoria,
        this.noticia.fechaPublicacion,
      ].every((v) => v.trim())
    ) {
      this.errorGuardado = 'Completá todos los campos obligatorios.';
      return;
    }
    this.noticia.imagenes = [...this.imagenes];
    this.guardando = true;
    const peticion = this.esEdicion
      ? this.noticiasService.actualizarDesdeApi(this.noticiaId, this.noticia)
      : this.noticiasService.crearDesdeApi(this.noticia);

    peticion
      .pipe(
        finalize(() => {
          this.guardando = false;
          this.cdr.markForCheck();
        }),
      )
      .subscribe({
        next: () => {
          this.cdr.markForCheck();
          alert(
            this.esEdicion ? 'Noticia actualizada correctamente.' : 'Noticia creada correctamente.',
          );
          this.router.navigate(['/admin/noticias']);
        },
        error: (error: HttpErrorResponse) => {
          this.cdr.markForCheck();
          this.errorGuardado = this.obtenerMensajeUpload(error, 'No se pudo guardar la noticia.');
        },
      });
  }

  seleccionarImagen(event: Event): void {
    const input = event.target as HTMLInputElement;
    const archivos = Array.from(input.files ?? []);
    input.value = '';
    if (!archivos.length) return;
    if (archivos.length + this.imagenes.length > 6) {
      this.errorImagen = 'Podés cargar hasta 6 imágenes por noticia.';
      return;
    }
    if (archivos.some((archivo) => !['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type) || archivo.size > 30 * 1024 * 1024)) {
      this.errorImagen = 'Seleccioná imágenes JPEG, PNG o WebP de hasta 30 MB cada una.';
      return;
    }
    this.errorImagen = '';
    this.subiendoImagen = true;
    this.subirSiguiente(archivos, 0);
  }

  private subirSiguiente(archivos: File[], indice: number): void {
    if (indice >= archivos.length) {
      this.subiendoImagen = false;
      this.cdr.markForCheck();
      return;
    }
    this.archivoUploadService.subir('noticias', archivos[indice]).subscribe({
      next: (respuesta) => {
        if (!this.imagenes.includes(respuesta.url)) this.imagenes.push(respuesta.url);
        if (!this.noticia.imagen) this.elegirPrincipal(respuesta.url);
        this.cdr.markForCheck();
        this.subirSiguiente(archivos, indice + 1);
      },
      error: (error: HttpErrorResponse) => {
        this.errorImagen = this.obtenerMensajeUpload(error, 'No se pudo subir una imagen.');
        this.subiendoImagen = false;
        this.cdr.markForCheck();
      },
    });
  }

  elegirPrincipal(url: string): void {
    if (!this.imagenes.includes(url)) return;
    this.noticia.imagen = url;
    this.imagenPreview = url;
  }

  eliminarImagen(url: string): void {
    if (this.subiendoImagen) return;
    this.imagenes = this.imagenes.filter((imagen) => imagen !== url);
    if (this.noticia.imagen === url) {
      this.noticia.imagen = this.imagenes[0] ?? '';
      this.imagenPreview = this.noticia.imagen;
    }
    this.cdr.markForCheck();
  }

  private asignarNoticia(noticia: Noticia): void {
    const { id, slug, ...noticiaSinId } = noticia;
    this.noticia = noticiaSinId;
    this.imagenes = [...new Set(noticia.imagenes?.length ? noticia.imagenes : [noticia.imagen])].filter(Boolean);
    this.imagenPreview = this.noticia.imagen;
  }

  private obtenerMensajeUpload(error: HttpErrorResponse, mensajePorDefecto: string): string {
    if (error.status === 401 || error.status === 403) {
      localStorage.removeItem('admin-token');
      localStorage.removeItem('admin-user');
      sessionStorage.removeItem('admin-token');
      sessionStorage.removeItem('admin-user');
      this.router.navigate(['/admin/login']);
      return 'Tu sesion vencio o no tiene permisos. Volve a iniciar sesion.';
    }

    if (error.status === 413) {
      return 'La imagen supera el límite de 30 MB. Seleccioná una foto más pequeña.';
    }

    if (error.error?.detail || error.error?.mensaje) {
      return error.error.detail ?? error.error.mensaje;
    }
    if (error.status === 400) return 'Revisá los campos y el formato de la imagen.';

    return `${mensajePorDefecto} Revisa que el backend este levantado.`;
  }
}
