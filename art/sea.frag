#version 300 es
precision highp float;
uniform vec2 uOff; uniform vec2 uRes; out vec4 o;
float h1(vec3 p){p=fract(p*vec3(.1031,.1030,.0973));p+=dot(p,p.yzx+33.33);return fract((p.x+p.y)*p.z);}
vec3 h3(vec3 p){p=fract(p*vec3(.1031,.1030,.0973));p+=dot(p,p.yxz+33.33);return fract((p.xxy+p.yxx)*p.zyx);}
float no(vec3 p){vec3 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);return mix(mix(mix(h1(i),h1(i+vec3(1,0,0)),f.x),mix(h1(i+vec3(0,1,0)),h1(i+vec3(1,1,0)),f.x),f.y),mix(mix(h1(i+vec3(0,0,1)),h1(i+vec3(1,0,1)),f.x),mix(h1(i+vec3(0,1,1)),h1(i+vec3(1,1,1)),f.x),f.y),f.z);}
float fbm(vec3 p){float a=.5,s=0.;for(int i=0;i<5;i++){s+=a*no(p);p=p*2.03+7.1;a*=.5;}return s;}

float ridge(float x,float s){float y=0.,a=1.;for(int i=0;i<6;i++){y+=a*abs(no(vec3(x*s,float(i)*3.1+s,1.))-.5);x=x*1.0+3.7;s*=2.1;a*=.52;}return y;}
vec3 sky(vec2 p){ // p.y 0 at the water, up
 float y=p.y/330.;vec3 c=mix(vec3(.80,.885,.925),vec3(.955,.968,.978),smoothstep(0.,1.,y));
 float cl=fbm(vec3(p.x*.0016,y*2.6,1.))*.6+fbm(vec3(p.x*.004,y*7.,5.))*.4;c=mix(c,vec3(.985,.99,.995),smoothstep(.42,.72,cl)*.6);
 for(int k=0;k<3;k++){float f=float(k);float hh=(ridge(p.x+f*777.,.0030+.0022*f)*(105.-f*24.)+4.-f*3.)*smoothstep(.12,.5,no(vec3(p.x*.0021+f*9.,2.,f))+.1);
  float m=smoothstep(1.2,-1.2,p.y-hh);vec3 ic=mix(vec3(.80,.89,.935),vec3(.66,.80,.875),f/2.);float lit=smoothstep(-.2,.25,ridge(p.x+f*777.-7.,.0030+.0022*f)-ridge(p.x+f*777.+7.,.0030+.0022*f)+.12*(fbm(vec3(p*.05,f))-.5));ic=mix(ic*.96,vec3(.95,.975,.99),lit*.75);
  ic=mix(ic,vec3(.80,.885,.925),.55-.22*f);c=mix(c,ic,m);}
 return mix(c,vec3(.86,.92,.95),exp(-p.y*.05)*.5);}
vec3 sea(vec2 p){float d=p.y;vec3 c=mix(vec3(.115,.50,.62),vec3(.075,.285,.415),smoothstep(0.,150.,d));c=mix(c,vec3(.067,.165,.27),smoothstep(90.,430.,d));
 vec2 q=vec2(p.x+d*.42,d);float r=fbm(vec3(q.x*.012,d*.0010,2.))*.7+fbm(vec3(q.x*.034,d*.002,8.))*.3;c+=vec3(.10,.36,.42)*pow(smoothstep(.40,.74,r),1.6)*exp(-d/190.)*.5;
 float su=fbm(vec3(p.x*.018,d*.16,3.));c+=vec3(.30,.55,.60)*smoothstep(.46,.75,su)*exp(-d/16.)*.75;
 for(int k=0;k<2;k++){vec2 g=p/(34.+float(k)*27.);vec2 i=floor(g);vec3 h=h3(vec3(i,float(k)+4.));float rr=length((fract(g)-.2-.6*h.xy)*(34.+float(k)*27.));c+=vec3(.5,.8,.85)*smoothstep(1.5+h.z,.2,rr)*step(.62,h.z)*.22*exp(-d/330.);}
 return c;}
void main(){vec2 f=gl_FragCoord.xy+uOff;vec3 c=vec3(0);for(int i=0;i<AA;i++)for(int j=0;j<AA;j++){vec2 q=f-.5+(vec2(i,j)+.5)/float(AA);c+=sea(vec2(q.x,uRes.y-q.y));}c/=float(AA*AA);c+=(h1(vec3(f,1.))-.5)/160.;o=vec4(c,1.);}