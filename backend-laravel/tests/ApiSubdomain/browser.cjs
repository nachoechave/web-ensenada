const {chromium} = require('/tests/node_modules/playwright');
const fs = require('node:fs');
(async () => {
  const browser = await chromium.launch({args: ['--no-sandbox', '--no-proxy-server', '--host-resolver-rules=MAP www.ensenada.gov.ar 127.0.0.1, MAP api.ensenada.gov.ar 127.0.0.1']});
  const context = await browser.newContext({ignoreHTTPSErrors: true, viewport: {width:1366,height:900}});
  const page = await context.newPage(); const web='https://www.ensenada.gov.ar', api='https://api.ensenada.gov.ar';
  // Drain only application fetches: global networkidle also waits on browser PDF/blob downloads.
  const pendingApi=new Set();
  const track=r=>r.url().startsWith(api+'/api/')&&['fetch','xhr'].includes(r.resourceType());
  page.on('request',r=>{if(track(r))pendingApi.add(r);});
  page.on('requestfinished',r=>pendingApi.delete(r));
  page.on('requestfailed',r=>pendingApi.delete(r));
  const waitForApi=async()=>{
    const deadline=Date.now()+30000;let quiet=0;
    while(quiet<2){
      if(Date.now()>deadline)throw Error('Consultas API pendientes: '+[...pendingApi].map(r=>r.url()).join(', '));
      await new Promise(resolve=>setTimeout(resolve,50));quiet=pendingApi.size?0:quiet+1;
    }
  };
  const navigate=async url=>{await waitForApi();return page.goto(url);};
  const errors=[]; const failed=[]; const successfulImages=new Set(); const successfulPdfStreams=new Set(); let checks=0;
  page.on('pageerror', e=>errors.push(e.message));
  page.on('requestfailed', r=> {if(r.url().startsWith(api)) failed.push([r.url(),r.failure()?.errorText,r.resourceType()]);});
  page.on('response', r=>{if(r.url().startsWith(api)){if([200,206].includes(r.status())&&r.url().startsWith(api+'/uploads/hacienda/')&&r.url().endsWith('.pdf')&&r.headers()['content-type']?.includes('application/pdf'))successfulPdfStreams.add(r.url());if(r.status()>=500)errors.push('API HTTP '+r.status()+' '+r.url());if(r.status()===200&&r.request().resourceType()==='image')successfulImages.add(r.url());}});
  page.on('dialog', d=>d.accept());
  const assert=(ok,label)=>{if(!ok)throw Error(label);checks++;};
  const response=(path,method,status)=>page.waitForResponse(r=>r.url()===api+path&&r.request().method()===method&&r.status()===status);
  const read=path=>page.evaluate(async url=>{const r=await fetch(url,{credentials:'include'});if(!r.ok)throw Error('HTTP '+r.status);return r.json();},api+path);
  const login=async role=>{
    await navigate(web+'/admin/login'); await page.locator('[name=email]').fill(role+'@example.test');
    await page.locator('[name=password]').fill('Synthetic-Production-Test-123!');
    await Promise.all([response('/api/auth/login','POST',200),page.getByRole('button',{name:'Ingresar',exact:true}).click()]);
    await page.waitForURL(web+'/admin');checks++;
  };
  const logout=async()=>{await waitForApi();await Promise.all([response('/api/auth/logout','POST',204),page.getByRole('button',{name:/Cerrar sesión/}).first().click()]);await page.waitForURL(web+'/admin/login');checks++;};
  await login('prensa');
  const cookies=await context.cookies(api);
  assert(cookies.some(c=>c.name==='__Host-WEB_ENSENADA_SESSION'&&c.domain==='api.ensenada.gov.ar'&&c.path==='/'&&c.httpOnly&&c.secure&&c.sameSite==='Strict'),'Cookie API exclusiva');
  assert(!(await context.cookies(web)).some(c=>c.name.includes('SESSION')),'JWT no se envía a WordPress');
  await navigate(web+'/admin/noticias/nueva');
  // Preview must work even when the document does not disclose a Referer.
  await page.evaluate(()=>{const m=document.createElement('meta');m.name='referrer';m.content='no-referrer';document.head.append(m);});
  await page.locator('[name=titulo]').fill('Crónica sintética API desde Chromium');
  await page.locator('[name=bajada]').fill('Integración entre dos orígenes HTTPS');
  await page.locator('[name=contenido]').fill('Contenido sintético; portada y seis fotografías optimizadas.');
  await page.locator('[name=estado]').selectOption('PUBLICADA');
  await page.locator('input[type=file]').setInputFiles(['original-4000.jpg','original.png','original.webp','original-4000.jpg','original.png','original.webp'].map(f=>'/results/'+f));
  await page.locator('.admin-gallery-item').nth(5).waitFor({timeout:60000}).catch(async error=>{
    console.error('Estado del formulario:',await page.locator('body').innerText());
    console.error('Errores API:',errors,'Red:',failed);throw error;
  });
  await page.waitForFunction(()=>{const imgs=[...document.querySelectorAll('.admin-gallery img')];return imgs.length===6&&imgs.every(i=>i.complete&&i.naturalWidth>0);});
  const sizes=await page.locator('.admin-gallery img').evaluateAll(imgs=>imgs.map(i=>[i.naturalWidth,i.naturalHeight]));
  assert(sizes.every(([w,h])=>Math.max(w,h)<=1920),'Seis fotos optimizadas/preview privado');
  await Promise.all([response('/api/admin/noticias','POST',201),page.getByRole('button',{name:'Crear noticia',exact:true}).click()]);
  await page.waitForURL(web+'/admin/noticias');
  const news=(await read('/api/admin/noticias')).find(n=>n.titulo==='Crónica sintética API desde Chromium');
  assert(news&&news.imagenes.length===6,'Persistencia de portada/galería');
  for(const width of [1920,1366,390]){
    await page.setViewportSize({width,height:900});await navigate(web+'/noticias/'+news.slug);
    await page.getByRole('heading',{name:news.titulo,exact:true}).waitFor();
    await page.waitForFunction(()=>[...document.querySelectorAll('main img')].some(i=>i.currentSrc.startsWith('https://api.ensenada.gov.ar/uploads/')&&i.complete&&i.naturalWidth>0));
    await page.screenshot({path:'/results/api-'+width+'.png',fullPage:true});checks++;
  }
  assert((await page.locator('meta[property="og:image"]').getAttribute('content')).startsWith(api+'/uploads/'),'OG imagen API');
  assert((await page.locator('link[rel=canonical]').getAttribute('href'))===web+'/noticias/'+news.slug,'Canonical conserva www');
  await page.setViewportSize({width:1366,height:900});await navigate(web+'/admin');await logout();await login('admin');
  for(const path of ['/admin/usuarios','/admin/noticias','/admin/hacienda','/admin/proveedores','/admin/sitio']){
    await Promise.all([page.waitForResponse(r=>r.url().startsWith(api+'/api/admin/')&&r.request().method()==='GET'&&r.status()===200),navigate(web+path)]);checks++;
  }
  const hero=page.locator('details').filter({has:page.locator('summary').filter({hasText:'Hero principal'})}).first();await hero.locator('summary').click();
  await Promise.all([response('/api/admin/archivos/sitio','POST',200),hero.locator('input[type=file]').setInputFiles('/results/original.webp')]);
  await page.waitForFunction(()=>[...document.querySelectorAll('img[alt^="Vista previa del hero"]')].some(i=>i.currentSrc.includes('api.ensenada.gov.ar/uploads/')&&i.complete&&i.naturalWidth>0));checks++;
  const intendencia=page.locator('details').filter({has:page.locator('summary').filter({hasText:'Intendencia / Municipio'})}).first();await intendencia.locator('summary').click();
  await Promise.all([response('/api/admin/archivos/sitio','POST',200),intendencia.locator('.gallery-upload input').setInputFiles('/results/original.png')]);
  await Promise.all([response('/api/admin/site-content','PUT',200),page.getByRole('button',{name:'Guardar y publicar',exact:true}).first().click()]);checks++;
  const cms=await read('/api/admin/site-content');assert(cms.hero.imagenes.some(x=>x.startsWith('/uploads/sitio/'))&&cms.intendencia.galeria.some(x=>x.startsWith('/uploads/sitio/')),'CMS conserva rutas relativas');
  await navigate(web+'/');await page.getByRole('heading',{name:'Portal sintético API',exact:true}).waitFor();checks++;
  await navigate(web+'/intendencia');await page.waitForFunction(()=>[...document.images].some(i=>i.currentSrc.includes('api.ensenada.gov.ar/uploads/sitio/')&&i.complete&&i.naturalWidth>0));checks++;
  // Fetch a synthetic private PDF through the real browser credentials/CORS path.
  const existing=(await read('/api/admin/hacienda')).find(p=>p.archivos.length);
  const pdf=Buffer.from(await page.evaluate(async url=>{const r=await fetch(url,{credentials:'include'});if(!r.ok)throw Error('Descarga privada falló');return [...new Uint8Array(await r.arrayBuffer())];},api+`/api/admin/hacienda/${existing.id}/archivos/${existing.archivos[0].id}/contenido`));checks++;
  await navigate(web+'/admin/hacienda/nueva');await page.locator('[name=titulo]').fill('Hacienda sintética navegador API');
  await page.locator('[name=descripcion]').fill('Dos documentos de prueba');await page.locator('[name=fecha]').fill('2026-11-30');
  await Promise.all([response('/api/admin/hacienda','POST',201),page.getByRole('button',{name:'Guardar borrador',exact:true}).click()]);
  await page.waitForURL(/\/admin\/hacienda\/editar\/\d+$/);const hid=Number(page.url().split('/').pop());checks++;
  for(const name of ['primero.pdf','segundo.pdf']){
    await Promise.all([response(`/api/admin/hacienda/${hid}/archivos`,'POST',201),page.locator('input[type=file]').setInputFiles({name,mimeType:'application/pdf',buffer:pdf})]);checks++;
  }
  await Promise.all([response(`/api/admin/hacienda/${hid}/archivos/orden`,'PUT',200),page.getByRole('button',{name:'Subir segundo.pdf',exact:true}).click()]);checks++;
  const download=page.waitForEvent('download');await page.getByRole('button',{name:'Revisar',exact:true}).first().click();assert((await download).suggestedFilename().endsWith('.pdf'),'Descarga privada administrativa desde formulario');
  await page.locator('[name=estado]').selectOption('PUBLICADA');await Promise.all([response(`/api/admin/hacienda/${hid}`,'PUT',200),page.getByRole('button',{name:'Guardar cambios',exact:true}).click()]);checks++;
  const hp=await read('/api/admin/hacienda/'+hid);await navigate(web+'/hacienda/'+hid);
  assert(await page.locator('a[href^="'+api+'/uploads/hacienda/"]').count()>0,'Enlace público Hacienda apunta al API');
  await navigate(web+'/admin/hacienda/editar/'+hid);await page.locator('[name=estado]').selectOption('BORRADOR');
  await Promise.all([response(`/api/admin/hacienda/${hid}`,'PUT',200),page.getByRole('button',{name:'Guardar cambios',exact:true}).click()]);
  assert(await page.evaluate(async url=>(await fetch(url,{credentials:'include'})).status,api+hp.archivos[0].url)===404,'Despublicación retira descarga pública');
  await Promise.all([response(`/api/admin/hacienda/${hid}/archivos/${hp.archivos[0].id}`,'DELETE',200),page.getByRole('button',{name:'Retirar segundo.pdf',exact:true}).click()]);checks++;
  await page.locator('[name=estado]').selectOption('ARCHIVADA');await Promise.all([response(`/api/admin/hacienda/${hid}`,'PUT',200),page.getByRole('button',{name:'Guardar cambios',exact:true}).click()]);checks++;
  await navigate(web+'/admin/proveedores');await page.locator('.upload-card input').first().fill('Proveedor sintético navegador API');
  await page.locator('.upload-card input[type=file]').setInputFiles({name:'proveedor.pdf',mimeType:'application/pdf',buffer:pdf});
  await Promise.all([response('/api/admin/proveedores/documentos','POST',201),page.getByRole('button',{name:'+ Cargar documento',exact:true}).click()]);
  const provider=(await read('/api/admin/proveedores/documentos')).find(p=>p.titulo==='Proveedor sintético navegador API');assert(!!provider,'Proveedor persistente');
  // ngModel updates the property rather than the value attribute: select by current input value.
  const index=await page.locator('.document-editor input[maxlength="180"]').evaluateAll(inputs=>inputs.findIndex(i=>i.value==='Proveedor sintético navegador API'));
  const card=page.locator('.document-editor').nth(index);await card.locator('input[type=checkbox]').uncheck();
  await Promise.all([response('/api/admin/proveedores/documentos/'+provider.id,'PUT',200),card.getByRole('button',{name:'Guardar',exact:true}).click()]);
  assert(await page.evaluate(async url=>(await fetch(url,{credentials:'include'})).status,api+provider.url)===404,'Proveedor oculto inaccesible públicamente');
  await navigate(web+'/admin/usuarios');await page.locator('[name=nombre]').fill('Operador sintético navegador');await page.locator('[name=email]').fill('browser-api-'+Date.now()+'@example.test');
  await page.locator('[name=password]').fill('Synthetic-Browser-123!');await page.locator('[name=rol]').selectOption('PRENSA');
  await Promise.all([response('/api/admin/usuarios','POST',201),page.getByRole('button',{name:'Crear usuario',exact:true}).click()]);checks++;
  await navigate(web+'/admin');await logout();
  assert(!(await context.cookies(api)).some(c=>c.name==='__Host-WEB_ENSENADA_SESSION'),'Logout elimina cookie');
  // Setting crossorigin or leaving an Angular view can cancel a duplicate image request.
  // Accept only image cancellations with a separately observed successful fetch of that URL.
  const cancelledDuplicates=failed.filter(([url,error,type])=>type==='image'&&error==='net::ERR_ABORTED'&&successfulImages.has(url));
  const cancelledViewerStreams=failed.filter(([url,error])=>error==='net::ERR_ABORTED'&&successfulPdfStreams.has(url));
  const unresolved=failed.filter(row=>!cancelledDuplicates.includes(row)&&!cancelledViewerStreams.includes(row));
  assert(errors.length===0,'Errores JS/API: '+errors.join('; '));assert(unresolved.length===0,'Solicitudes API fallidas: '+JSON.stringify(unresolved));
  fs.writeFileSync('/results/browser-result.json',JSON.stringify({checks,errors,failed:unresolved,cancelledDuplicates,cancelledViewerStreams,newsId:news.id,slug:news.slug,sizes},null,2));
  console.log('OK '+checks+' comprobaciones Chromium real entre orígenes HTTPS; formularios/CSRF/cookies/6 fotos/CMS/usuarios');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
