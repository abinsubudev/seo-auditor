#version 300 es
precision highp float;
uniform vec2 uOff; uniform vec2 uRes; out vec4 o;
float h1(vec3 p){p=fract(p*vec3(.1031,.1030,.0973));p+=dot(p,p.yzx+33.33);return fract((p.x+p.y)*p.z);}
vec3 h3(vec3 p){p=fract(p*vec3(.1031,.1030,.0973));p+=dot(p,p.yxz+33.33);return fract((p.xxy+p.yxx)*p.zyx);}
float no(vec3 p){vec3 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);return mix(mix(mix(h1(i),h1(i+vec3(1,0,0)),f.x),mix(h1(i+vec3(0,1,0)),h1(i+vec3(1,1,0)),f.x),f.y),mix(mix(h1(i+vec3(0,0,1)),h1(i+vec3(1,0,1)),f.x),mix(h1(i+vec3(0,1,1)),h1(i+vec3(1,1,1)),f.x),f.y),f.z);}
float fbm(vec3 p){float a=.5,s=0.;for(int i=0;i<5;i++){s+=a*no(p);p=p*2.03+7.1;a*=.5;}return s;}
// flat broken faces: linear noise on a grid of tetrahedra, so every cell is a plane and they all meet
float chip(vec3 p){p=p+(p.x+p.y+p.z)/3.;vec3 i=floor(p),f=fract(p);vec3 g=step(f.yzx,f.xyz),l=1.-g;vec3 i1=min(g.xyz,l.zxy),i2=max(g.xyz,l.zxy);
 float a=max(f.x,max(f.y,f.z)),c=min(f.x,min(f.y,f.z)),b=f.x+f.y+f.z-a-c;
 return h1(i)*(1.-a)+h1(i+i1)*(a-b)+h1(i+i2)*(b-c)+h1(i+1.)*c-.5;}
float hull(vec3 p,vec3 c,vec3 s,float seed,float r){p=(p-c)/s;float d=-9.;for(int i=0;i<15;i++){vec3 n=h3(vec3(float(i)*1.7+seed,seed*2.3,float(i)))*2.-1.;n=normalize(n+vec3(0,.001,0));d=max(d,dot(p,n)-(.72+.25*h1(vec3(i,seed,2.))));}d=max(d,length(p)-1.12);return d*min(s.x,min(s.y,s.z));}
float smin(float a,float b,float k){float h=clamp(.5+.5*(b-a)/k,0.,1.);return mix(b,a,h)-k*h*(1.-h);}
float base(vec3 p){
 vec3 q=p+.05*(vec3(no(p*2.7),no(p*2.7+9.),no(p*2.7+19.))-.5);
 float d=hull(q,vec3(-.10,.10,0),vec3(.46,.80,.5),3.,1.);
 d=smin(d,hull(q,vec3(.24,-.02,.06),vec3(.42,.74,.5),17.,1.),.03);
 d=smin(d,hull(q,vec3(-.56,-.06,.12),vec3(.42,.60,.5),11.,1.),.03);
 d=smin(d,hull(q,vec3(.62,-.08,.05),vec3(.46,.62,.55),23.,1.),.03);
 d=smin(d,hull(q,vec3(-.02,-.42,0),vec3(1.18,.62,.92),31.,1.),.14);
 d=smin(d,hull(q,vec3(.02,-.82,0),vec3(1.10,.80,.84),47.,1.),.22);
 d=smin(d,hull(q,vec3(.06,-1.10,0),vec3(.62,.66,.6),53.,1.),.22);
 return d;}
float map(vec3 p){float d=base(p);if(d>.25)return d-.12;
 float up=smoothstep(-.1,.15,p.y);
 d+=chip(p*vec3(2.3,1.7,2.3)+1.)*.29;
 d+=chip(p*vec3(5.2,3.4,5.2)+4.)*.13;
 d+=chip(p*vec3(12.,8.,12.)+9.)*.034;
 d+=(fbm(p*vec3(7,3.2,7))-.5)*mix(.03,.022,up);
 d+=abs(no(p*vec3(11.,2.2,11.)+3.)-.5)*.03*up;   // melt grooves
 d+=.05*exp(-pow((p.y+.015)*14.,2.));             // notch cut by the water
 return d;}
vec3 nor(vec3 p,float e){vec2 k=vec2(1,-1);return normalize(k.xyy*map(p+k.xyy*e)+k.yyx*map(p+k.yyx*e)+k.yxy*map(p+k.yxy*e)+k.xxx*map(p+k.xxx*e));}
float sha(vec3 p,vec3 l){float r=1.,t=.03;for(int i=0;i<26;i++){float d=map(p+l*t);r=min(r,9.*d/t);t+=clamp(d,.02,.12);if(r<.01||t>2.2)break;}return clamp(r,0.,1.);}
float ao(vec3 p,vec3 n){float s=0.,w=1.;for(int i=1;i<=5;i++){float e=.05*float(i)*float(i)*.45+.02;s+=(e-map(p+n*e))*w;w*=.7;}return clamp(1.-1.6*s,0.,1.);}
float thin(vec3 p,vec3 l){float s=0.;for(int i=1;i<=5;i++){float e=.07*float(i);s+=max(0.,e+map(p+l*e));}return clamp(s*.75,0.,1.);}
float caus(vec2 p){float t=0.;for(int i=0;i<3;i++){p+=vec2(sin(p.y*1.7+float(i)*2.),cos(p.x*1.5+float(i)));t+=1.-abs(sin(p.x*2.+sin(p.y*2.3)));p*=1.35;}return pow(clamp(t/3.,0.,1.),4.);}
vec4 shot(vec2 px){
 vec2 u=vec2((px.x-380.)/200.,(215.-px.y)/200.);
 vec3 ro=vec3(u,3.2),rd=vec3(0,0,-1);float t=1.6;bool hit=false;
 for(int i=0;i<190;i++){float d=map(ro+rd*t);if(d<.0012){hit=true;break;}t+=d*.5;if(t>5.2)break;}
 if(!hit)return vec4(0);
 vec3 p=ro+rd*t;vec3 n=nor(p,.0035),nb=nor(p,.03);
 vec3 l=normalize(vec3(-.62,.62,.52));
 float s=sha(p+n*.01,l),a=ao(p,n),th=1.-thin(p,-n*.6-rd*-.2);
 float df=clamp(dot(n,l),0.,1.);
 float edge=clamp(length(n-nb)*1.1,0.,1.);
 vec3 c;
 float grain=fbm(p*vec3(26,18,26));
 // above
 vec3 snow=vec3(.985,.99,1.),ice=vec3(.70,.86,.93),deep=vec3(.16,.58,.74);
 float sn=smoothstep(.05,.55,n.y+(grain-.5)*.5);
 vec3 alb=mix(mix(ice,vec3(.90,.95,.98),grain),snow,sn);
 alb=mix(alb,deep,smoothstep(.60,.80,fbm(p*vec3(3.4,1.3,3.4)+2.))*.75*(1.-sn));   // blue seams
 vec3 A=alb*(df*s*vec3(1.18,1.12,1.02)*.95+a*mix(vec3(.36,.50,.62),vec3(.60,.72,.82),n.y*.5+.5));
 A+=deep*.22*(1.-a)+vec3(.35,.75,.86)*.25*pow(1.-df*s,2.)*edge;
 A=mix(A,vec3(.10,.52,.68),.55*exp(-max(p.y,0.)*13.));
 // below
 float dp=clamp(-p.y/1.95,0.,1.);
 vec3 wl=normalize(vec3(-.35,.9,.35));float wd=clamp(dot(n,wl)*.5+.5,0.,1.);
 vec3 wt=mix(vec3(.56,.93,.97),vec3(.12,.62,.79),smoothstep(0.,.42,dp));wt=mix(wt,vec3(.05,.30,.48),smoothstep(.35,1.,dp));
 float lt=.30+.95*wd*wd;
 vec3 B=wt*lt*(.50+.72*a);
 B+=vec3(.55,.95,1.)*caus(p.xz*2.4+p.y*vec2(.9,.5))*.55*exp(-dp*5.)*clamp(n.y+.55,0.,1.);
 B+=vec3(.35,.85,.95)*edge*.16*(1.-dp);
 B*=.86+.28*grain;
 float rim=pow(1.-clamp(n.z,0.,1.),2.5);B=mix(B,mix(vec3(.10,.45,.60),vec3(.07,.18,.30),dp),rim*.55);
 c=mix(B,A,smoothstep(-.004,.004,p.y));
 c=c/(1.+max(c-0.85,0.)*.6);
 return vec4(clamp(c,0.,1.),1.);}
void main(){vec4 s=vec4(0);vec2 f=vec2(gl_FragCoord.x,gl_FragCoord.y)+uOff;float k=760./uRes.x;
 for(int i=0;i<AA;i++)for(int j=0;j<AA;j++){vec2 q=(f-.5+(vec2(i,j)+.5)/float(AA));s+=shot(vec2(q.x,uRes.y-q.y)*k);}
 s/=float(AA*AA);o=vec4(s.a>0.?s.rgb/s.a:vec3(0),s.a);}
