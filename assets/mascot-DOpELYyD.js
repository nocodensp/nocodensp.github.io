import{i as e,n as t,r as n}from"./fuse-DfwNe50G.js";import{An as r,Io as i,Is as a,J as o,Kr as s,Ls as c,Qr as l,R as u,Z as d,Zi as f,Zr as p,cr as m,fs as h,kt as g,oi as _,wo as v}from"./three.core-DSrHsnE-.js";import{s as y}from"./main-CsYn_lik.js";import{canvasTexture as ee}from"./textures-C9XHttYr.js";var b={smile:.75,open:0,width:.17,round:0,skew:0,eye:1,happyL:0,happyR:0,lid:0,tilt:0,brow:0,browY:0,browT:0,browS:0,blush:.25,x:0,y:0},x={smile:{},joy:{open:.85,smile:1,width:.2,happyL:1,happyR:1,blush:.8},wow:{eye:1.18,smile:0,open:.8,width:.085,round:1,brow:1,browY:1,blush:.3},focus:{smile:.8,skew:.2,width:.15,lid:.45,tilt:.25,brow:1,browY:-.3,browT:.26,blush:0},think:{smile:-.1,skew:.35,width:.1,eye:.85,brow:1,browS:1,browY:.3,x:.07,y:.05,blush:0},curious:{smile:.5,open:.25,width:.13,eye:1.12,brow:1,browY:.7,browS:.5,x:-.05,y:.02},wink:{open:.5,smile:1,width:.19,happyR:1,blush:.6}},S=`
varying vec2 vP;
uniform float smile, open, width, round_, skew, eye, happyL, happyR, lid, tilt, brow, browY, browT, browS, blush, blink;
uniform vec2 look;

float cover(float d) { float a = max(fwidth(d), 1e-4); return 1.0 - smoothstep(-a, a, d); }

void main() {
  float s = vP.x < 0.0 ? -1.0 : 1.0;
  vec2 q = vP - look - vec2(s * 0.36, 0.06);
  float happy = s < 0.0 ? happyL : happyR;

  // Eye: a pill that blinks and squints, an arc when it smiles
  float h = max(0.175 * eye * (1.0 - blink * 0.9), 0.022);
  float w = 0.125;
  float r = min(w, h);
  vec2 b = abs(q) - vec2(w - r, h - r);
  float pill = length(max(b, 0.0)) + min(max(b.x, b.y), 0.0) - r;
  pill = max(pill, q.y - (0.215 - lid * 0.16 + s * q.x * tilt));
  float cx = clamp(q.x, -0.13, 0.13);
  float arc = length(vec2(q.x - cx, q.y - (0.065 - 6.5 * cx * cx))) - 0.038;
  float dEye = mix(pill, arc, happy);

  // Brow
  float bx = clamp(q.x, -0.1, 0.1);
  float by = 0.265 + browY * 0.035 + browS * (s > 0.0 ? 0.03 : -0.03) + s * bx * browT;
  float dBrow = length(vec2(q.x - bx, q.y - by)) - 0.017;

  // Mouth: a line that bends, and opens
  vec2 m = vP - look * 0.6 - vec2(0.0, -0.235);
  float mx = clamp(m.x, -width, width);
  float u = mx / width;
  float belly = mix(1.0 - u * u, sqrt(max(1.0 - u * u, 0.0)), round_);
  float mid = smile * 0.06 * u * u + skew * mx * 0.5;
  float top = mid + round_ * open * 0.075 * belly;
  float bottom = mid - open * 0.13 * belly;
  float gap = max(m.y - top, bottom - m.y);
  float dMouth = length(vec2(m.x - mx, max(gap, 0.0))) - 0.021;
  float inside = cover(length(vec2(m.x - mx, max(gap, 0.0))) + max(abs(m.x) - width, 0.0) - 0.002) * smoothstep(0.12, 0.3, open) * step(abs(m.x), width);
  float tongue = cover(length((m - vec2(0.0, bottom - 0.0)) / vec2(1.0, 0.8)) - 0.065) * inside * (1.0 - round_);

  vec3 cyan = vec3(0.33, 0.83, 1.0);
  vec3 pink = vec3(1.0, 0.36, 0.5);
  float aEye = cover(dEye);
  float aBrow = cover(dBrow) * brow;
  float aMouth = cover(dMouth);
  float glint = cover(length(q - vec2(-0.042, h * 0.45)) - 0.028) * aEye * (1.0 - happy) * smoothstep(0.5, 0.8, h / 0.175);

  // Soft light around the shapes, like a screen
  float glow = 0.3 * exp(-max(dEye, 0.0) * 24.0) + 0.2 * exp(-max(dMouth, 0.0) * 30.0);
  vec2 ck = (vP - look * 0.4 - vec2(s * 0.57, -0.17)) / vec2(0.1, 0.06);
  float cheek = blush * 0.6 * (1.0 - smoothstep(0.5, 1.0, length(ck)));

  vec3 col = cyan;
  float a = glow;
  col = mix(col, pink, smoothstep(0.0, 0.12, cheek)); a = max(a, cheek);
  col = mix(col, cyan, aEye); a = max(a, aEye);
  col = mix(col, vec3(1.0), glint * 0.95);
  col = mix(col, cyan, max(aBrow, aMouth)); a = max(a, max(aBrow, aMouth));
  col = mix(col, vec3(0.02, 0.03, 0.14), inside); a = max(a, inside);
  col = mix(col, pink, tongue);
  if (a < 0.004) discard;
  gl_FragColor = vec4(pow(col, vec3(2.2)), a); // the colours above are picked as seen on screen
  #include <colorspace_fragment>
}`;function te(){let e=Object.keys(b).filter(e=>e!==`x`&&e!==`y`),t=e=>e===`round`?`round_`:e,n={look:{value:new a},blink:{value:0}};e.forEach(e=>{n[t(e)]={value:b[e]}});let r=new p(new f(1.5,.9),new v({uniforms:n,transparent:!0,depthWrite:!1,toneMapped:!1,vertexShader:`varying vec2 vP; void main() { vP = position.xy; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }`,fragmentShader:S}));r.renderOrder=2;let i=b,o=0,s=0,c={x:0,y:0};return{mesh:r,express(e,t=4){i={...b,...x[e]},o=t},talk(e){s=e},update(r,a,l,u,d,f){o>0&&(o-=r,o<=0&&(i=b));let p=Math.min(1,r*11);if(e.forEach(e=>{let r=i[e];e===`happyR`&&(r=Math.max(r,f));let a=n[t(e)];a.value+=(r-a.value)*p}),s>0){s-=r;let e=.15+.5*Math.abs(Math.sin(a*10.5))*(.55+.45*Math.sin(a*4.3));n.open.value+=(e-n.open.value)*Math.min(1,r*22)}c.x+=(i.x+l*.07-c.x)*p,c.y+=(i.y+u*.04-c.y)*p,n.look.value.set(c.x,c.y),n.blink.value=d}}}function C(){let v=(t,n={})=>e({color:t,roughness:.32,clearcoat:.8,clearcoatRoughness:.25,...n},!0),b=v(`#2F8FD0`),x=v(`#49B3E6`),S=v(`#26215C`,{roughness:.4}),C=v(`#1F2A66`,{roughness:.15,clearcoat:1}),ne=v(`#C9CCDA`,{roughness:.5}),w=new l({color:`#FFFFFF`}),T=new r,E=new r;T.add(E);let D=new r;D.position.y=1.55,E.add(D);let O=new p(new n(1.9,1.38,1.3,6,.42),b);D.add(O);let k=new p(new n(1.55,.92,.2,6,.26),C);k.position.set(0,-.02,.6),D.add(k);let A=new p(new d(.62,32),new l({color:`#2E4C94`,transparent:!0,opacity:.55}));A.scale.set(1.15,.5,1),A.position.set(-.08,.12,.711),D.add(A);let j=te();j.mesh.position.set(0,-.02,.722),D.add(j.mesh);let M=new p(new u(.9,.035,.02),w);M.position.set(.05,.6,.64),D.add(M);let N=new p(new u(.45,.035,.02),w);N.position.set(0,-.56,.63),D.add(N),[-1,1].forEach(e=>{let t=new p(new g(.42,.42,.26,32),S);t.rotation.z=Math.PI/2,t.position.set(+e,-.02,0),D.add(t);let n=new p(new h(.07,.022,8,24),w);n.rotation.y=Math.PI/2,n.position.set(e*1.14,.12,.1),D.add(n)});let P=[],F=v(`#1C78BE`,{roughness:.3});[[.55,.95,.2,.22],[.95,1.12,.1,.16],[.3,1.3,0,.14],[.8,1.5,.2,.12],[1.1,1.38,-.1,.1],[.6,1.72,.1,.08]].forEach(([e,t,n,r],i)=>{let a=new p(new u(r,r,r),F);a.position.set(e,t,n),a.userData={base:new c(e,t,n),phase:i*.9},D.add(a),P.push(a)});let I=new r;I.position.y=.25,E.add(I);let L=new p(new g(.28,.32,.25,24),S);L.position.y=.72,I.add(L);let R=[[0,-.72],[.36,-.68],[.58,-.5],[.68,-.15],[.7,.25],[.66,.55],[.5,.64],[0,.66]].map(([e,t])=>new a(e,t)),z=new p(new m(R,40),S);z.scale.z=.85,I.add(z);let B=new p(new h(.6,.07,12,48),ne);B.rotation.x=Math.PI/2,B.scale.y=.85,B.position.y=-.4,I.add(B);let V=ee(256,256,(e,t)=>{e.fillStyle=`#2E4F8E`,e.beginPath(),e.roundRect(8,8,t-16,t-16,40),e.fill(),e.strokeStyle=`#26215C`,e.fillStyle=`#26215C`,e.lineWidth=12,e.lineCap=`round`,[[60,20,60,120,100,120,100,236],[128,20,128,90,170,90,170,130],[200,20,200,60],[236,160,180,160,180,236],[20,170,70,170,70,236],[140,236,140,190]].forEach(t=>{e.beginPath(),e.moveTo(t[0],t[1]);for(let n=2;n<t.length;n+=2)e.lineTo(t[n],t[n+1]);e.stroke()}),[[60,120],[170,130],[140,190],[100,160]].forEach(([t,n])=>{e.beginPath(),e.arc(t,n,14,0,Math.PI*2),e.fill()})}),H=new p(new f(.62,.62),new _({map:V,transparent:!0,roughness:.4,emissive:`#3FC0EE`,emissiveMap:V,emissiveIntensity:.12}));H.position.set(0,.08,.59),I.add(H);let U=e=>{let n=new r;n.position.set(e*.72,.42,0);let a=new p(new o(.17,.62,8,16),x);a.position.y=-.4,n.add(a);let s=new r;s.position.y=-.86;let c=new p(new i(.2,20,16),S);c.scale.set(1,1.1,.7),s.add(c);for(let e=0;e<4;e++){let t=new p(new o(.05,.14,4,8),S);t.position.set(-.12+e*.08,-.2-(e===1||e===2?.03:0),0),s.add(t)}let l=new p(new o(.05,.12,4,8),S);return l.position.set(e*.18,-.04,.03),l.rotation.z=e*.9,s.add(l),t(s),n.add(s),I.add(n),{shoulder:n,hand:s}},W=U(-1),G=U(1);W.shoulder.rotation.z=-.25,G.shoulder.rotation.z=.25,t(D,P),t(I),T.traverse(e=>{e.isMesh&&(e.castShadow=e!==j.mesh)});let K=new a,q=new a,J={k:0},Y={k:0},X={k:0},Z=2,Q=0,$=new c;function re(){y.killTweensOf(J),y.timeline().to(J,{k:1,duration:.35,ease:`power2.out`}).to(J,{k:1,duration:1.6}).to(J,{k:0,duration:.5,ease:`power2.inOut`}),y.timeline().to(Y,{k:1,duration:.12}).to(Y,{k:0,duration:.2,delay:.5})}function ie(e,t){let n=T.position.clone().sub($);$.copy(T.position);let r=n.length()/Math.max(e,.001);Q+=(Math.min(1,r/6)-Q)*Math.min(1,e*6),E.position.y=Math.sin(t*1.8)*.08+.15;let i=s.clamp(n.x/Math.max(e,.001),-8,8);E.rotation.z+=(Math.sin(t*1.1)*.03-i*.04-E.rotation.z)*Math.min(1,e*5),E.rotation.x=Q*.25,q.lerp(K,.08),D.rotation.y=q.x*.45,D.rotation.x=-q.y*.18+Math.sin(t*.9)*.03,W.shoulder.rotation.z=s.lerp(-.25-Q*.5,-2.5,J.k),W.shoulder.rotation.x=s.lerp(Q*.6,-.2,J.k),W.hand.rotation.z=J.k*Math.sin(t*12)*.45,G.shoulder.rotation.z=.25+Q*.5+Math.sin(t*1.6)*.04,G.shoulder.rotation.x=Q*.6,t>Z&&(Z=t+2.5+Math.random()*3,y.to(X,{k:1,duration:.08,yoyo:!0,repeat:1})),j.update(e,t,q.x,q.y,X.k,Y.k),P.forEach(e=>{let n=(t*.25+e.userData.phase*.17)%1;e.position.copy(e.userData.base),e.position.y+=n*.5,e.position.x+=n*.15,e.scale.setScalar(1-n),e.rotation.set(n*2,n*3,0)})}return{root:T,head:D,update:ie,waveHello:re,express:j.express,talk:j.talk,setMouse(e,t){K.set(e,t)}}}export{C as createMascot};