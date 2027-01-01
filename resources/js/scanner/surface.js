import { taps, bias, neurons } from './surface-model.js';

const clamp=(v,lo,hi)=>Math.max(lo,Math.min(hi,v));

// Local white balance can mistake a broad pale fill for the illuminant.
// Recover a bounded amount of its colour only if both paper margins
// give consistent evidence of the same shift towards the interior.
function panelTint({tint,cols,rows},levels,pitch,height) {
    const field=new Float32Array(rows*2);
    if (!tint || cols<20) return field;
    const colour=(i,c)=>250/tint[c][i]-250/tint[1][i];
    for (let y=0;y<rows;y++) {
        const a=y*cols, b=a+cols-1;
        const diff=(i,d,c)=>(colour(i+3*d,c)+colour(i+5*d,c))*.5-colour(i,c);
        const r=diff(a,1,0), s=diff(a,1,2), u=diff(b,-1,0), v=diff(b,-1,2);
        const left=Math.hypot(r,s), right=Math.hypot(u,v);
        if (Math.min(left,right)<3 || r*u+s*v<.62*left*right) continue;
        const len=Math.hypot(r+u,s+v);
        let support=0;
        for (let x=2;x<cols-2;x++) {
            const t=x/(cols-1);
            const dr=colour(a+x,0)-colour(a,0)*(1-t)-colour(b,0)*t;
            const db=colour(a+x,2)-colour(a,2)*(1-t)-colour(b,2)*t;
            if (dr*(r+u)+db*(s+v)>len*3) support++;
        }
        if (support<.68*cols) continue;
        // A mix of pale boxes and white fields can share the same margins.
        // In that case the surviving local colours are the better guide.
        const start=Math.floor(Math.max(0,y-1)*height/rows)*pitch*3;
        const end=Math.ceil(Math.min(rows,y+2)*height/rows)*pitch*3;
        let total=0, coloured=0;
        for (let k=start;k<end;k+=9) {
            if (!Number.isFinite(levels[k]) || levels[k]>1.25) continue;
            const rg=levels[k+1], bg=levels[k+2];
            if (Math.max(0,rg,bg)-Math.min(0,rg,bg)>.36) coloured++;
            total++;
        }
        if (!total) continue;
        const confidence=clamp(1.38-2.8*coloured/total,0,1);
        const amount=confidence*Math.min(5.2,Math.min(left,right)-1.5,.4*len)/len;
        field[y*2]=(r+u)*amount;
        field[y*2+1]=(s+v)*amount;
    }
    return field;
}

// Measure low-chroma paper only. A cell covered in print has no estimate
// and cannot contribute observations to the surrounding patches.
function measure({data,width:w,height:h},step,cols,rows) {
    const levels=new Float32Array(cols*rows*3).fill(NaN);
    for (let y=0;y<h;y+=step) {
        for (let x=0;x<w;x+=step) {
            const x1=Math.min(w,x+step), y1=Math.min(h,y+step);
            let sum=0, red=0, blue=0, count=0, low=255, high=0;
            for (let j=y;j<y1;j++) {
                for (let i=(j*w+x)*4;i<(j*w+x1)*4;i+=4) {
                    const r=data[i], g=data[i+1], b=data[i+2];
                    if (Math.min(r,g,b)<184 || Math.max(r,g,b)-Math.min(r,g,b)>22) continue;
                    low=Math.min(low,g);
                    high=Math.max(high,g);
                    sum+=r+g*2+b;
                    red+=r-g;
                    blue+=b-g;
                    count++;
                }
            }
            if (count*2<(y1-y)*(x1-x) || high-low>31) continue;
            const k=((y/step)*cols+x/step)*3;
            levels[k]=(248-sum/(count*4))/16;
            levels[k+1]=red/(count*10);
            levels[k+2]=blue/(count*10);
        }
    }
    return levels;
}

function predict(input,output,i) {
    let a=bias[0], b=bias[1], c=bias[2];
    const end=input.length+1;
    for (let j=0;j<neurons.length;j++) {
        const w=neurons[j];
        let z=w[0];
        // One tap contains three channels. Preserve summation order.
        for (let k=0;k<input.length;k+=3) {
            z+=input[k]*w[k+1];
            z+=input[k+1]*w[k+2];
            z+=input[k+2]*w[k+3];
        }
        if (z>0) {
            a+=z*w[end];
            b+=z*w[end+1];
            c+=z*w[end+2];
        }
    }
    output[i]=a;
    output[i+1]=b;
    output[i+2]=c;
}

// Spatial regression of paper tone in (248-Y, R-G, B-G). Estimate only
// lighting and residual tint. The net cannot generate glyphs or geometry.
function corrections(levels,cols,rows,panels) {
    const input=new Float32Array(taps.length*3);
    const delta=new Float32Array(levels.length);
    const offsets=Int32Array.from(taps,([x,y])=>3*(x+y*cols));
    const radius=Math.max(...taps.map(([x])=>Math.abs(x)));
    for (let y=0;y<rows;y++) {
        const at=(y+.5)*panels.length/2/rows-.5;
        let r=0, b=0;
        for (let j=Math.max(0,Math.floor(at)-1);j<=Math.min(panels.length/2-1,Math.ceil(at)+1);j++) {
            const w=(2-Math.abs(j-at))*.25;
            r+=panels[j*2]*w;
            b+=panels[j*2+1]*w;
        }
        const tintLength=Math.hypot(r,b);
        for (let x=0;x<cols;x++) {
            const i=3*(y*cols+x);
            if (!Number.isFinite(levels[i])) continue;
            let valid=0, low=Infinity, high=-Infinity, mono=true;
            const border=x<radius || x>=cols-radius;
            for (let j=0;j<offsets.length;j++) {
                let p=i+offsets[j];
                // A vertical overflow is already out of bounds. Check
                // horizontal wrapping only for cells near the perimeter.
                if (!Number.isFinite(levels[p]) || (border && (x+taps[j][0]<0 || x+taps[j][0]>=cols))) p=i;
                else valid++;
                const light=levels[p], red=levels[p+1], blue=levels[p+2];
                input[j*3]=light;
                input[j*3+1]=red;
                input[j*3+2]=blue;
                high=Math.max(high,light);
                low=Math.min(low,light);
                if (red || blue) mono=false;
            }
            if (valid<9) continue;
            // A uniform sheet or a hard step between two printed tones
            // gives no evidence of a wrinkle. Avoid learning a false ramp.
            if (!r && !b) {
                if (high-low<=.18) continue;
                let ramp=false;
                for (let j=0;j<input.length;j+=3) {
                    if (input[j]>low+.09 && input[j]<high-.09) { ramp=true; break; }
                }
                if (!ramp) continue;
            }
            predict(input,delta,i);
            const edge=clamp((Math.min(x,cols-x-1)/cols-.018)*31,0,1);
            const tint=edge*clamp((delta[i]+.12)*7,.35,1);
            const hue=tintLength*tint;
            const luma=clamp(16*(levels[i]-delta[i])-hue,-9,24);
            const dr=mono && !hue ? 0 : clamp(10*(delta[i+1]-levels[i+1])+r*tint,-6,6);
            const db=mono && !hue ? 0 : clamp(10*(delta[i+2]-levels[i+2])+b*tint,-6,6);
            const dg=luma-(dr+db)/4;
            delta[i]=dg+dr;
            delta[i+1]=dg;
            delta[i+2]=dg+db;
        }
    }
    return delta;
}

// Interpolate the correction, not the image. Keep the same pixels for
// dark ink, chromatic strokes, thin grey rules, stamps and signatures.
export function restoreSurface(image,lighting) {
    const {width:w,height:h,data}=image;
    if (Math.min(w,h)<96) return;
    const step=Math.max(2,Math.ceil(Math.sqrt(w*h/230000)));
    const cols=Math.ceil(w/step), rows=Math.ceil(h/step);
    const levels=measure(image,step,cols,rows);
    const panels=lighting ? panelTint(lighting,levels,cols,rows) : new Float32Array(0);
    const delta=corrections(levels,cols,rows,panels);
    const stride=w*4, previous=new Uint8Array(w);
    for (let i=0;i<w;i++) previous[i]=data[i*4+1];
    const row=new Float32Array(cols*3);
    const leftColumn=new Uint32Array(w),fraction=new Float64Array(w);
    for (let x=1;x<w-1;x++) {
        const u=clamp((x+.5)/step-.5,0,cols-1),k=Math.min(cols-2,Math.floor(u));
        leftColumn[x]=3*k;
        fraction[x]=u-k;
    }
    for (let y=1;y<h-1;y++) {
        const v=clamp((y+.5)/step-.5,0,rows-1), top=Math.floor(v), t=v-top;
        const a=top*cols*3, b=Math.min(rows-1,top+1)*cols*3;
        for (let j=0;j<row.length;j++) row[j]=delta[a+j]+(delta[b+j]-delta[a+j])*t;
        let west=data[y*stride+1];
        for (let x=1,i=y*stride+4;x<w-1;x++,i+=4) {
            const r=data[i], g=data[i+1], blue=data[i+2], north=previous[x], left=west;
            previous[x]=west=g;
            const lo=Math.min(r,g,blue), chroma=Math.max(r,g,blue)-lo;
            if (lo<183 || chroma>=24 || (!lighting && lo>=250)) continue;
            const ridge=Math.max(Math.min(left,data[i+5]),Math.min(north,data[i+stride+1]))-g;
            if (ridge>=5) continue;
            const weight=Math.min(1,(lo-183)/38,(24-chroma)/10,(5-ridge)/3);
            const p=leftColumn[x];
            for (let ch=0;ch<3;ch++) {
                const shift=row[p+ch]+(row[p+ch+3]-row[p+ch])*fraction[x];
                data[i+ch]+=weight*shift;
            }
        }
    }
}
