/* DCP DC17 — permanent, brand-led world map. No Hostinger server pins or reveal/disappear loop. */
(async () => {
  const mapCanvas = document.getElementById('map');
  const logoCanvas = document.getElementById('logo');
  if (!mapCanvas || !logoCanvas) return;

  const brandSvg = new Image();
  brandSvg.decoding = 'async';
  const brandSvgReady = new Promise(resolve => {
    brandSvg.addEventListener('load', () => resolve(true), { once: true });
    brandSvg.addEventListener('error', () => resolve(false), { once: true });
  });
  brandSvg.src = document.documentElement.dataset.digiplLogoSrc || '/assets/brand/digipl-icon.svg';
  try { if (!brandSvg.naturalWidth) await brandSvgReady; } catch (_) { return; }
  if (!brandSvg.naturalWidth) return;

  const MASK = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAOAfAP8HAAAAAAAAAAAAAAAAAAAAAADo//z//wcAAAAAAAACAAAAAAAAAAAAhvvw//8PAPABAAAAwAMAAAAAAAAAwADkw////wEABAAAAABgAAAAAAAAAADAUT8A/v8PAAAAAAwA/j8AuAEAAAAAcBHtDcD/fwAAAAAwAPz/fwMAABCAAQD5w/wD8P8FAAAcAIL7//9//xOAAP/ff0668QD/HwAA+A8At///////v3/w/////x8++B8AAOD/1//7////////jP////+/+AE/gAcAn9f//////////w/w/////wEs4AEAAHz+////////////gL////8HeAAcAADg5///////////9ADgAf7/f4AnAAAAAH78////////H0QAAAiA//8f8AcAAIBB4////////38ADwAQAOD//5//AQAAHAT/////////A3AAAAAA/v//+T8AAGDz//////////8DAQAAAMD/////AwAAsP//////////LwAAAAAA6P///2IAAAD+//////////8CAAAAAAD///8/CAAA4P//////////JwAAAAAA8P///wYAAAD+/unz/////z8AAAAAAAD///8HAAAA/pgPPP//////MQAAAAAA8P//PwAAAMBD9v7n/////wcBAAAAAAD///8AAAAAPkD7f/7///8hEAAAAAAA4P//DwAAAIDhAv/n////f8YAAAAAAAD8//8AAAAA+AdE//////8jDwAAAAAAgP//AwAAAMD/APD/////PxgAAAAAAADw/x8AAAAA/n/v//////8HAAAAAAAAAPwDAgAAAOD////7////fwAAAAAAAACgHyAAAACA//9/f/7///8DAAAAAAAAAPQBAAAAAPj//+cv+P//PwAAAAAAAAAAHjAAAADA/////g/+//8EAAAAAAAAAOBhCAAAAP7//99/4D//AAAAAAAAAAAAPAMEAADA////+Qf84BcAAAAAAAAAAAA/AAAAAPz//58fgAf+QAAAAAAAAAAAAA8AAADg////ewA4gA8EAAAAAAAAAADAAAAAAPz//38BgAP4QQAAAAAAAAAAAAgPAADA////zwAwgAwQAAAAAAAAAAAA9Q8AAPj///8HAAVIAAAAAAAAAAAAAID/AQAA////fwBAAAAQAAAAAAAAAAAA+P8AAGDh//8DAAA0GAAAAAAAAAAAAID/HwAAAPj/HwAAgMIBAAAAAAAAAAAA/P8BAACA//8AAAAYXgAAAAAAAAAAAMD/fwAAAPz/BwAAAOOBAQAAAAAAAAAA/P8/AACA/z8AAABgbtQBAAAAAAAAAOD//w8AAPD/AwAAAAQIeAAAAAAAAAAA/P//AQAA/z8AAACAA4APAQAAAAAAAID//w8AAPD/AwAAAAARsEAAAAAAAAAA+P9/AAAA/j8AAAAAAAAAAAAAAAAAAAD//wcAAPD/QwAAAACAIwAAAAAAAAAA8P9/AAAA/z8EAAAAAD8GIAAAAAAAAAD8/wMAAPD/cQAAAAD4ZwAAAAAAAAAAgP8/AAAA/w8HAAAAgP8HAAAAAAAAAAD4/wMAAOD/MAAAAAD//wEBAAAAAAAAgP8PAAAA/g8DAAAA+P8fAAAAAAAAAAD4PwAAAOB/EAAAAID//wMAAAAAAAAAgP8DAAAA/AMAAAAA+P9/AAAAAAAAAAD8HwAAAMA/AAAAAID//wcAAAAAAAAAwP8BAAAA+AEAAAAA8P9/AAAAAAAAAAD8DwAAAIAPAAAAAAAP/gMAAAAAAAAAwB8AAAAAAAAAAAAAEIAfAAEAAAAAAAD+AwAAAAAAAAAAAAAA8AEgAAAAAAAA4AcAAAAAAAAAAAAAAAAAAAYAAAAAAABeAAAAAAAAAAAAAAAAwAAwAAAAAAAAwAMAAAAAAAAAAAAAAAAIgAEAAAAAAAAeAAAAAAAAAAAAAAAAAAAMAAAAAAAA4AEAAAAAAAAAAAAAAAAAAAAAAAAAAAAPAAAAAAAAAAABAAAAAAAAAAAAAAAAcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAOAAAAAAAAAAAAAAAAAAAAAAAAAAAAwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAAAAB4AEDwn/8HAAAAAAAAAAAwAAAAAACA/P/h/////w8AAAAAAAAAwAcAAAD4////z///////PwAAAAAAHALwAACA//////////////8HAADw/y///wMAAP7/////////////HwAA+P///38AAID///////////////8AAPL/////BwAO////////////////DwAA8P////8HEPD//////////////z8AAOD/////////////////////////H/AfwP//////////////////////////////////////////////////////////////////////////////////////';
  const bin = atob(MASK), bits = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) bits[i] = bin.charCodeAt(i);
  const land = (lat, lon) => {
    const col = ((Math.floor((lon + 180) / 2) % 180) + 180) % 180;
    const row = Math.min(89, Math.max(0, Math.floor((90 - lat) / 2)));
    const index = row * 180 + col;
    return (bits[index >> 3] >> (index & 7)) & 1;
  };
  const css = name => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  const brandPixel = (data, p) => {
    const r=data[p], g=data[p+1], b=data[p+2], a=data[p+3];
    return a>128 && ((r>140 && r>g*1.35 && r>b*1.2) || (b>40 && b>r*1.25 && g>18));
  };
  const zones = () => Array.from(document.querySelectorAll(
    '.dcp-hero-kicker,#status,#domain,.dcp-hero-copy,.dcp-hero-ctas,.dcp-hero-trust,.dcp-section-head h2,.dcp-cloud-boundary h2'
  )).filter(el => !el.hidden).map(el => {
    const r=el.getBoundingClientRect();
    return {l:r.left-12,t:r.top-10,r:r.right+12,b:r.bottom+10};
  });
  const inside = (x,y,areas) => areas.some(a=>x>=a.l&&x<=a.r&&y>=a.t&&y<=a.b);

  const renderLogo = () => {
    const S=240, dpr=Math.min(window.devicePixelRatio||1,2);
    logoCanvas.width=S*dpr; logoCanvas.height=S*dpr;
    const ctx=logoCanvas.getContext('2d'), sample=document.createElement('canvas');
    sample.width=S; sample.height=S;
    const sx=sample.getContext('2d');
    sx.drawImage(brandSvg,0,0,S,S);
    const pixels=sx.getImageData(0,0,S,S).data;
    const blue=css('--dcp-logo-blue')||'#02334E';
    const red=css('--dcp-logo-red')||'#C22528';
    ctx.setTransform(dpr,0,0,dpr,0,0);
    ctx.clearRect(0,0,S,S);
    const gap=7, radius=2.1, offset=(S%gap)/2+gap/2;
    for(let y=offset;y<S;y+=gap) for(let x=offset;x<S;x+=gap){
      const p=(Math.floor(y)*S+Math.floor(x))*4;
      if(!brandPixel(pixels,p)) continue;
      ctx.fillStyle=pixels[p]>pixels[p+2]?red:blue;
      ctx.beginPath();ctx.arc(x,y,radius,0,Math.PI*2);ctx.fill();
    }
  };

  const renderMap = () => {
    const W=mapCanvas.clientWidth, H=mapCanvas.clientHeight;
    if(!W||!H) return;
    const dpr=Math.min(window.devicePixelRatio||1,2);
    mapCanvas.width=Math.round(W*dpr);mapCanvas.height=Math.round(H*dpr);
    const ctx=mapCanvas.getContext('2d');
    ctx.setTransform(dpr,0,0,dpr,0,0);
    ctx.clearRect(0,0,W,H);
    const mobile=W<640;
    const mapWidth=mobile?Math.max(W*2.35,H*.78):Math.max(W*1.04,H*2.2);
    const mapHeight=mapWidth*138/360;
    const mapLeft=(W-mapWidth)/2+(25/360)*mapWidth;
    const mapTop=(H-mapHeight)/2;
    const spacing=mobile?7.5:8.5, radius=mobile?1.1:1.25;
    const blocked=zones();
    ctx.fillStyle=css('--dcp-map-dot')||'#02334E';ctx.globalAlpha=Number(css('--dcp-map-opacity'))||.44;
    for(let y=0;y<=H;y+=spacing){
      const lat=80-(y-mapTop)/mapHeight*138;
      if(lat>80||lat< -58) continue;
      for(let x=0;x<=W;x+=spacing){
        if(inside(x,y,blocked)) continue;
        const lon=(((-180+(x-mapLeft)/mapWidth*360)%360)+540)%360-180;
        if(!land(lat,lon)) continue;
        ctx.beginPath();ctx.arc(x,y,radius,0,Math.PI*2);ctx.fill();
      }
    }

    ctx.globalAlpha=1;
    /* Only explicitly consented target-device locations arrive from the Cloud. */
    const markers=Array.isArray(window.DCP_DEVICE_MARKERS)?window.DCP_DEVICE_MARKERS:[];
    for(const marker of markers){
      const lat=Number(marker.lat),lon=Number(marker.lon);
      if(!Number.isFinite(lat)||!Number.isFinite(lon)||lat< -58||lat>80||lon< -180||lon>180) continue;
      let x=mapLeft+(lon+180)/360*mapWidth;
      const y=mapTop+(80-lat)/138*mapHeight;
      if(x<0)x+=mapWidth;else if(x>W)x-=mapWidth;
      if(x<0||x>W||y<0||y>H||inside(x,y,blocked)) continue;
      ctx.save();ctx.strokeStyle=css('--dcp-red')||'#C22528';ctx.fillStyle=css('--dcp-red')||'#C22528';ctx.lineWidth=1.5;
      ctx.globalAlpha=.18;ctx.beginPath();ctx.arc(x,y,12,0,Math.PI*2);ctx.stroke();
      ctx.globalAlpha=.38;ctx.beginPath();ctx.arc(x,y,7.5,0,Math.PI*2);ctx.stroke();
      ctx.globalAlpha=.98;ctx.beginPath();ctx.arc(x,y,4.1,0,Math.PI*2);ctx.fill();ctx.restore();
    }
  };

  let frame=0;
  const redraw=()=>{
    if(frame)cancelAnimationFrame(frame);
    frame=requestAnimationFrame(()=>{frame=0;renderMap();renderLogo();});
  };
  window.addEventListener('resize',redraw,{passive:true});
  window.addEventListener('digipl:theme',redraw);
  if(document.fonts&&document.fonts.ready)document.fonts.ready.then(redraw);
  window.addEventListener('load',redraw,{once:true});
  redraw();

  async function refreshDeviceMarkers(){
    if(window.DCP_MAP_DEMO||document.hidden||!navigator.onLine)return;
    try{
      const response=await fetch('/api/v1/public/device-map',{headers:{Accept:'application/json'}});
      if(!response.ok)return;
      const payload=await response.json();
      window.DCP_DEVICE_MARKERS=Array.isArray(payload.markers)?payload.markers:[];
      renderMap();
    }catch(_){}
  }
  if(!window.DCP_MAP_DEMO){
    refreshDeviceMarkers();
    window.setInterval(refreshDeviceMarkers,900000);
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshDeviceMarkers();});
  }
})();
