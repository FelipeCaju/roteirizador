(function () {
  const config = window.routerLocationTracking;
  if (!config) return;
  const queueKey = 'track7-location-queue-v1';
  const maxAge = 6 * 60 * 60 * 1000;
  const maxItems = 100;
  let watchId = null;
  let lastSentAt = 0;

  const readQueue = () => {
    try { return JSON.parse(localStorage.getItem(queueKey) || '[]').filter(item => Date.now() - item.queuedAt < maxAge); } catch (_) { return []; }
  };
  const writeQueue = queue => localStorage.setItem(queueKey, JSON.stringify(queue.slice(-maxItems)));
  const setStatus = text => { if (config.status) config.status.textContent = text; };
  const setButton = active => {
    if (!config.button) return;
    config.button.innerHTML = active ? '<i class="fa-solid fa-circle-check"></i> Localização ativa' : '<i class="fa-solid fa-satellite-dish"></i> Ativar localização';
    config.button.classList.toggle('location-active', active);
  };
  const request = payload => fetch(config.endpoint, { method:'POST', headers:{'Content-Type':'application/json'}, credentials:'same-origin', body:JSON.stringify(payload) })
    .then(response => response.ok ? response.json() : Promise.reject(new Error('http_' + response.status)))
    .then(data => { if (!data.ok) throw new Error(data.message || 'not_ok'); return data; });
  const enqueue = payload => { const queue = readQueue(); queue.push({...payload, queuedAt:Date.now()}); writeQueue(queue); };
  const flush = async () => {
    if (!navigator.onLine) return false;
    let queue = readQueue();
    while (queue.length) {
      const item = queue[0];
      const payload = {...item}; delete payload.queuedAt;
      try { await request(payload); queue.shift(); writeQueue(queue); }
      catch (_) { return false; }
    }
    return true;
  };
  const submit = async position => {
    const now = Date.now();
    if (now - lastSentAt < 15000) return;
    lastSentAt = now;
    const payload = { csrf_token:config.csrfToken, route_id:config.routeId, lat:position.coords.latitude, lng:position.coords.longitude, accuracy:position.coords.accuracy, heading:position.coords.heading, speed:position.coords.speed };
    if (!navigator.onLine) { enqueue(payload); setStatus('Sem internet · posição será enviada ao reconectar.'); return; }
    await flush();
    try { const data = await request(payload); setStatus('Localização ativa · atualizada às ' + data.received_at); }
    catch (_) { enqueue(payload); setStatus('Sem conexão com o servidor · posição ficou na fila.'); }
  };
  const start = () => {
    if (!navigator.geolocation) { window.routerToast?.('error', 'Localização indisponível', 'Este aparelho não oferece geolocalização.'); return; }
    setStatus('Solicitando permissão de localização...');
    watchId = navigator.geolocation.watchPosition(position => submit(position), error => {
      setStatus(error.code === 1 ? 'Permissão de localização negada.' : 'Não foi possível obter sua posição.');
      window.routerToast?.('warning', 'Localização não ativada', config.status.textContent);
    }, {enableHighAccuracy:true, maximumAge:10000, timeout:15000});
    setButton(true); flush();
  };
  config.button?.addEventListener('click', () => {
    if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; setButton(false); setStatus('Compartilhamento pausado.'); return; }
    start();
  });
  window.addEventListener('online', () => flush().then(ok => { if (ok && readQueue().length === 0 && watchId !== null) setStatus('Conexão restabelecida · localização sincronizada.'); }));
})();
