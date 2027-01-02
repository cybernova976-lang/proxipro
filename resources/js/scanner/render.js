import { formLight, formPixel, cleanPaper } from './form-light.js';
import { restoreSurface } from './surface.js';
import { textOffset, ruleRow } from './form-rules.js';
import { fullPage, projection } from './geometry.js';
import { foldLight, hasGlare } from './lighting.js';
import { liftCreases } from './creases.js';
import { printDetail, clarifyPrint } from './fine-print.js';
import { trimCardBackground } from './card.js';
import { folded } from './profiles.js';

// Smooth the residuals along the paper edge. Fade out each displacement
// towards the opposite edge so a curled foot doesn't distort the heading.
function profile(values, length, scale, hinge, start, span) {
    const out = new Float32Array(length);
    if (!values) return out;
    const n = values.length-1;
    const smooth = values.map((v,i) => {
        if (i===0 || i===n) return 0;
        // A book has a corner in the middle of its outline. Averaging over
        // this point rounds the corner and brings the desk back into view.
        const r = Math.min(i,n-i,hinge && Math.abs(i/n-.5)<.09 ? 1 : 4);
        let sum = 0;
        for (let k = -r; k <= r; k++) sum += values[i+k]*(r+1-Math.abs(k));
        return sum / ((r+1)**2);
    });
    for (let i = 0; i < length; i++) {
        const u=Math.min(1,Math.max(0,i/(length-1)*span-start));
        const t = u*n, f = Math.floor(t);
        const notch = hinge ? Math.max(0,1-Math.abs(u-.5)/.08) : 0;
        out[i] = scale*(smooth[f]+(smooth[Math.ceil(t)]-smooth[f])*(t-f))*(1+.09*notch);
    }
    return out;
}

// Interpolate the grid on the original photo so straightening the ruling
// and correcting the perspective take just one resampling pass.
function meshRow(mesh, v, width, height) {
    const line = v*(mesh.length-1), a = mesh[Math.floor(line)], b = mesh[Math.ceil(line)];
    const t = line%1;
    return a.map(([x,y],i) => [
        (x+(b[i][0]-x)*t)*(width-1), (y+(b[i][1]-y)*t)*(height-1),
    ]);
}

function rectify(image, corners, curves, auto, reliable, mesh, lines, fine, hd, rules, margin) {
    const { data, width, height } = image;
    const points = corners.map(([x, y]) => [x * (width - 1), y * (height - 1)]);
    const side = i => Math.hypot(points[i][0] - points[(i + 1) % 4][0], points[i][1] - points[(i + 1) % 4][1]) + 1;
    let w = Math.round(Math.max(side(0), side(2))), h = Math.round(Math.max(side(1), side(3)));
    const matrix = projection(points);
    const [a, b, c, d, e, f, g, k] = matrix;
    if (auto) {
        // Approximate the original proportions from both ends of a trapezoid.
        // Using only the widest end makes pages photographed obliquely look squat.
        let ratio = Math.sqrt((side(0)*side(2))/(side(1)*side(3)));
        if (reliable) {
            // Estimate the lengths of the two axes in camera coordinates.
            // Bound the correction because phone focal lengths vary.
            const focal = .85*Math.max(width,height);
            const estimate = Math.hypot(a-g*width/2,d-g*height/2,focal*g)
                / Math.hypot(b-k*width/2,e-k*height/2,focal*k);
            ratio = Math.min(ratio*1.2,Math.max(ratio/1.2,estimate));
        }
        const limit = reliable ? 1.55 : 1.24;
        const factor = Math.min(limit, Math.max(reliable ? 1/limit : .8, w/(h*ratio)));
        w = Math.round(w / Math.min(1,factor));
        h = Math.round(h * Math.max(1,factor));
    }
    // Keep correction profiles anchored to the detected document. Sample
    // additional source pixels outside it during the same perspective pass.
    const [left,topGap,right,bottomGap] = margin || [0,0,0,0];
    const spanX=1+left+right, spanY=1+topGap+bottomGap;
    w=Math.round((w-1)*spanX)+1;
    h=Math.round((h-1)*spanY)+1;
    // Sample small originals more densely in the same perspective pass.
    // Keep larger originals at native scale and respect the mobile pixel cap.
    const density = fine ? Math.max(1, Math.min(hd ? 2 : 1.5, (hd ? 2200 : 1800)/Math.max(w,h))) : 1;
    const scaleLimit = Math.min(density, Math.sqrt(8_000_000/(w*h)));
    w = Math.max(2,Math.floor(w*scaleLimit));
    h = Math.max(2,Math.floor(h*scaleLimit));
    const [t,r,s,l] = curves || [];
    // If both sides turn in together, a folded spread needs correction
    // all the way through the middle instead of just along the edges.
    const wide = folded(l,r), tall = folded(t,s);
    const north = profile(t,w,height-1,tall,left,spanX), south = profile(s,w,height-1,tall,left,spanX);
    const west = profile(l,h,width-1,wide,topGap,spanY), east = profile(r,h,width-1,wide,topGap,spanY);
    const output = new Uint8ClampedArray(w * h * 4);
    const local=rules && new Float32Array(w);
    let dst = 0;
    const falloff = reliable ? 2 : 4;
    for (let row = 0; row < h; row++) {
        const samples = mesh && meshRow(mesh,row/(h-1),width,height);
        const v = row / (h - 1)*spanY-topGap, up = tall ? 1-v : (1-v)**falloff, down = tall ? v : v**falloff;
        const {shift,bow}=lines && v>0 && v<1 ? textOffset(lines,v) : {shift:0,bow:0};
        if (local) ruleRow(rules,v,local,left,spanX);
        for (let col = 0; col < w; col++) {
            const u = col / (w - 1)*spanX-left, z = v+shift*(u-.5)+bow*(4*(u-.5)**2-.25)+(local ? local[col] : 0);
            const scale = 1 / (1 + g * u + k * z);
            let x = (a * u + b * z + c) * scale, y = (d * u + e * z + f) * scale;
            if (samples) {
                const pos = col/(w-1)*(samples.length-1), j = Math.min(samples.length-2,Math.floor(pos));
                const p = samples[j], q = samples[j+1];
                x = p[0]+(q[0]-p[0])*(pos-j);
                y = p[1]+(q[1]-p[1])*(pos-j);
            } else if (curves) {
                x += west[row]*(wide ? 1-u : (1-u)**falloff) + east[row]*(wide ? u : u**falloff);
                y += north[col]*up + south[col]*down;
            }
            if (x < -.5 || x > width-.5 || y < -.5 || y > height-.5) {
                // Leave the padding transparent until after measuring paper white.
                output.fill(255,dst,dst+3);
                dst += 4;
                continue;
            }
            x = Math.max(0,Math.min(width-1,x));
            y = Math.max(0,Math.min(height-1,y));
            const xi = Math.floor(x), yi = Math.floor(y);
            const top = 4 * (yi * width + xi), right = xi < width - 1 ? 4 : 0;
            const bottom = top + (yi < height - 1 ? 4 * width : 0);
            const tx = x - xi, ty = y - yi;
            const detail = fine && xi>0 && yi>0 && xi<width-2 && yi<height-2
                ? printDetail(data,top,4*width,tx,ty) : 0;
            for (let ch = 0; ch < 3; ch++) {
                const s = top + ch, t = bottom + ch;
                output[dst++] = (1 - ty) * (data[s] * (1 - tx) + data[s + right] * tx)
                    + ty * (data[t] * (1 - tx) + data[t + right] * tx) + detail;
            }
            output[dst++] = 255;
        }
    }
    return { data: output, width: w, height: h };
}

// Sample the paper independently of the ink. Dark illustrations must not
// become local white points, nor should a coloured stamp set the paper tint.
function paperLight(data, w, h, ruled, sheet) {
    const tile = Math.max(12, Math.ceil(Math.min(w,h) / (sheet ? 44 : 25)));
    const cols = Math.ceil(w/tile), rows = Math.ceil(h/tile);
    const shades = new Float32Array(cols*rows), bins = new Uint32Array(256);
    const even = new Uint8Array(shades.length);
    const whites = [[],[],[]];
    const tint = (ruled || sheet) && whites.map(() => new Float32Array(shades.length).fill(1));
    for (let row = 0; row < rows; row++) {
        for (let col = 0; col < cols; col++) {
            bins.fill(0);
            const x1 = Math.min(w, (col+1)*tile), y1 = Math.min(h,(row+1)*tile);
            let count = 0;
            for (let y = row*tile; y < y1; y += 2) {
                for (let x = col*tile; x < x1; x += 2) {
                    const p = 4*(y*w+x);
                    if (!data[p+3]) continue;
                    bins[(data[p]+2*data[p+1]+data[p+2]) >> 2]++;
                    count++;
                }
            }
            if (!count) continue;
            let value = 255, target = count*.16;
            while (value > 0 && (target -= bins[value]) > 0) value--;
            shades[row*cols+col] = value;
            // A soft shadow has a narrow band of paper tones beneath the
            // highlights. Do not raise a photograph or a dark printed block.
            let paper = 0;
            for (let k=value;k>=Math.max(0,value-14);k--) paper += bins[k];
            even[row*cols+col] = paper > count*.44;
            if (value < (sheet ? 74 : 95)) continue;
            let r = 0, g = 0, b = 0;
            for (let y = row*tile; y < y1; y += 2) {
                for (let x = col*tile; x < x1; x += 2) {
                    const p = 4*(y*w+x);
                    if (!data[p+3]) continue;
                    if (Math.abs((data[p]+2*data[p+1]+data[p+2])/4-value) > 5) continue;
                    r += data[p]; g += data[p+1]; b += data[p+2];
                }
            }
            const avg = (r+2*g+b)/4;
            if (!avg || Math.min(r,g,b) < avg*.6 || Math.max(r,g,b) > avg*1.52) continue;
            whites[0].push(avg/r); whites[1].push(avg/g); whites[2].push(avg/b);
            if (tint) [r,g,b].forEach((value,i) => {
                tint[i][row*cols+col] = Math.max(.82,Math.min(1.22,avg/value));
            });
        }
    }
    const balance = whites.map(values => values.length > shades.length*.20
        ? values.sort((a,b) => a-b)[Math.floor(values.length/2)] : 1);
    if (sheet) {
        // Track the local colour of the lighting only on smooth paper.
        // A stamp, a photograph or a dark line must not set the white point.
        tint.forEach((channel,ch) => {
            for (let i=0;i<channel.length;i++) {
                const change = channel[i]-balance[ch];
                channel[i] = even[i] && shades[i]>=74
                    ? balance[ch]+Math.min(.085,Math.max(-.085,change)) : balance[ch];
            }
        });
    }
    // Fill dark islands from neighbouring tiles, retaining real broad shadows.
    const ref = shades.slice().sort()[Math.floor(shades.length*.75)];
    const light = new Float32Array(shades.length);
    for (let y = 0; y < rows; y++) {
        for (let x = 0; x < cols; x++) {
            const i = y*cols+x;
            // Follow gentle light falloff towards a page edge. Require
            // similarly exposed neighbours so a lone dark tile stays dark.
            const edge = Math.min(x,y,cols-1-x,rows-1-y) < 3;
            const dim = edge && even[i] && shades[i] > ref*.38 && shades[i] < ref*.74;
            let support = 0, rising = 0, neighbour = 0;
            for (let j = Math.max(0,y-2); j <= Math.min(rows-1,y+2); j++) {
                for (let k = Math.max(0,x-2); k <= Math.min(cols-1,x+2); k++) {
                    const distance = Math.abs(j-y)+Math.abs(k-x);
                    const index = j*cols+k;
                    if (dim && distance && even[index] && Math.abs(shades[index]-shades[i])<24) {
                        support++;
                        if (shades[index]>shades[i]+4) rising++;
                    }
                    neighbour = Math.max(neighbour,shades[index]*(1-.086*distance));
                }
            }
            const shadow = support>=3 && rising>=2;
            light[i] = (ruled || sheet) && even[i] ? Math.max(74,shades[i]) :
                Math.max(78,ref*(shadow ? .46 : .63),shades[i],neighbour*(shadow ? .96 : 1));
        }
    }
    return {light, balance, tile, cols, rows, ref, tint};
}

// A small high-pass on dark strokes makes fine text clearer without
// thresholding away the light ink of a signature or watermark.
function edges(data, w, h) {
    // Keep only the three source rows needed by the cross-shaped kernel.
    const strength = new Uint8Array(w*h);
    let up = new Uint8Array(w), row = new Uint8Array(w), down = new Uint8Array(w);
    for (let y=0; y<h; y++) {
        const start = y*w;
        for (let x=0, j=start*4; x<w; x++, j+=4) down[x] = (data[j]+2*data[j+1]+data[j+2]) >> 2;
        if (y>=2) {
            for (let x=1; x<w-1; x++) {
                const mean = (row[x-1]+row[x+1]+up[x]+down[x])/4;
                strength[start-w+x] = Math.max(0,mean-row[x]-2);
            }
        }
        const next = up;
        up=row;
        row=down;
        down=next;
    }
    return strength;
}

// On dark covers the brightest parts are lettering. Using them to
// estimate paper white produces light patches around the characters.
function lightOnDark({width:w,height:h,data}) {
    let dark=0,light=0;
    for (let j=1;j<=48;j++) for (let i=1;i<=48;i++) {
        const p=4*(Math.floor(j*h/49)*w+Math.floor(i*w/49));
        const value=(data[p]+2*data[p+1]+data[p+2])/4;
        if (value<90) dark++;
        if (value>165) light++;
    }
    return dark>48*48*.68 && light>48*48*.01;
}

// Intersecting the intact sides of a damaged page can leave triangles
// of desk at folded corners. Only mask a tapering patch connected to the
// outside colour. Keep the whole rectangle for manual and original views.
function trimFoldedCorners(source,{width:w,height:h,data},corners) {
    const limit=Math.floor(Math.min(w,h)*.19);
    if (limit<20) return;
    const light=(rgb,p)=>(rgb[p]+2*rgb[p+1]+rgb[p+2])/4;
    const patches=[];
    for (const [i,[x,y]] of corners.entries()) {
        const [u,v]=corners[(i+2)%4];
        const sx=Math.round((x+.007*(x-u))*(source.width-1));
        const sy=Math.round((y+.007*(y-v))*(source.height-1));
        if (sx<0 || sy<0 || sx>=source.width || sy>=source.height) continue;
        const outside=4*(sy*source.width+sx);
        const at=(col,row)=>4*((i<2 ? row : h-1-row)*w+(i===0 || i===3 ? col : w-1-col));
        const start=at(0,0), desk=light(source.data,outside);
        // A single interior sample might fall on a printed letter.
        let paper=0;
        for (let k=5;k<=10;k++) {
            const d=Math.round(limit*k/10);
            paper=Math.max(paper,light(data,at(d,d)));
        }
        if (paper-desk<50 || [0,1,2].some(c=>Math.abs(data[start+c]-source.data[outside+c])>36)) continue;
        const threshold=desk+.74*(paper-desk);
        const widths=[];
        for (let row=0;row<limit;row++) {
            let col=0;
            while (col<limit && light(data,at(col,row))<threshold) col++;
            if (!col || col===limit) break;
            widths.push(col);
        }
        // A stamp, a solid block or a strip along just one edge is not a
        // dog-ear. Both ends of the diagonal must reach a page boundary.
        const n=widths.length, span=widths[Math.floor(n*.05)];
        if (n<limit*.08 || span<limit*.08 || widths.at(-1)>span*.2) continue;
        const aligned=widths.filter((width,row)=>Math.abs(width/span+row/n-1)<.23);
        if (aligned.length>=.85*n) patches.push({at,widths});
    }
    if (patches.length<2) return;
    for (const {at,widths} of patches) {
        // Never follow an ink stroke branching off into the margin.
        let extent=widths[0];
        for (let y=0;y<widths.length;y++) {
            extent=Math.min(extent,widths[y]);
            for (let x=0;x<extent;x++) {
                const p=at(x,y);
                data[p]=data[p+1]=data[p+2]=255;
                data[p+3]=0; // Ignore padding when estimating paper brightness.
            }
        }
    }
}

export function render({
    image, corners, curves, mode, auto = false, printed = false, onColour = false, card = false, mesh, lines, rules, margin,
    straighten = true, reduceFold = true, sharpen = true, restorePaper = true, surface = true, hd = false, profile, separate = false,
}) {
    const sheet = onColour && mode==='document' && !mesh;
    const text = mode==='document' && auto && !mesh && !curves && lines;
    const fine = text && sharpen;
    const output = rectify(image,corners,curves,auto,card || printed || onColour,mesh,straighten && text,fine,hd,straighten && text && rules,margin);
    const { width:w, height:h, data } = output;
    if (auto && card && !margin) trimCardBackground(image,output,corners);
    if (mode === 'original' || (mode==='document' && auto && !card && lightOnDark(output))) {
        for (let i=3; i<data.length; i+=4) data[i] = 255;
        if (card) output.glare = hasGlare(output,fullPage());
        return output;
    }
    if (auto && separate && !card && !margin && restorePaper && mode==='document') {
        trimFoldedCorners(image,output,corners);
    }
    const form = !!(restorePaper && text && rules?.length);
    const style = mode==='document' && auto && !card && restorePaper ? profile : null;
    const letter = style==='text', notes = style==='notes';
    const lighting = paperLight(data,w,h,!!mesh || notes,sheet || form || letter);
    if (form) formLight(lighting);
    const { light, balance, tile, cols, rows, ref, tint } = lighting;
    const fold = !mesh && foldLight(output,curves);
    output.fold = !!fold;
    output.glare = hasGlare(output,fullPage());
    const document = mode === 'document';
    const detail = document ? edges(data,w,h) : null;
    // Preserve more shadow detail in portraits than on an illustrated
    // sheet. Leave colour and monochrome modes completely independent.
    const book = style==='book', poster = style==='poster';
    const boost = book ? .12 : poster ? .23 : .4;
    const minimum = book ? .78 : poster ? .65 : .41;
    const emphasis = book ? .34 : poster ? .56 : .78;
    const neutral = !document ? .45 : book ? .62 : poster ? .85 : 1;
    const [red,green,blue] = balance.map(b => 1+(b-1)*neutral);
    const rgb = new Float32Array(3);
    // Horizontal interpolation is identical on every row.
    const columns = new Uint16Array(w), weights = new Float64Array(w);
    for (let x=0; x<w; x++) {
        const position = Math.min(cols-1,Math.max(0,(x+.5)/tile-.5));
        columns[x] = Math.floor(position);
        weights[x] = position-columns[x];
    }
    // Consecutive scan lines share the same two horizontal light profiles.
    // Keep just these two rows, at full precision until the final blend.
    const channels=tint ? [light,...tint] : [light];
    let upper=new Float64Array(4*w), lower=new Float64Array(4*w), cached=-1;
    function horizontal(row,base) {
        for (let x=0;x<w;x++) {
            const dx=weights[x],left=base+columns[x],right=Math.min(left+1,base+cols-1);
            for (let c=0;c<channels.length;c++) {
                const t=channels[c];
                row[4*x+c]=t[left]*(1-dx)+t[right]*dx;
            }
        }
    }
    let i = 0;
    for (let y = 0; y < h; y++) {
        const ty = Math.min(rows-1,Math.max(0,(y+.5)/tile-.5));
        const top = Math.floor(ty)*cols, dy = ty % 1;
        if (cached!==top) {
            if (cached+cols===top && cached>=0) {
                const prev=upper;
                upper=lower;
                lower=prev;
            } else horizontal(upper,top);
            horizontal(lower,Math.min(top+cols,(rows-1)*cols));
            cached=top;
        }
        for (let x = 0; x < w; x++, i += 4) {
            if (!data[i+3]) { data[i+3] = 255; continue; }
            const p=4*x;
            let shade = upper[p]*(1-dy)+lower[p]*dy;
            if (fold && reduceFold) {
                const pos = fold.vertical ? x : y;
                const white = fold.paper(x,y);
                // Correct illumination only. Limit gain over stamps, illustrations
                // and dense print, even when they cross the binding.
                if (white > 82 && shade > white) {
                    shade -= Math.min(shade*.26,shade-white)*fold.weight[pos];
                }
            }
            const gain = 255/shade;
            if (mode === 'mono') {
                const gray = (data[i]*77+data[i+1]*150+data[i+2]*29)/256;
                data[i] = data[i+1] = data[i+2] = (gray*gain-195)*5+128;
            } else if (document && tint) {
                // One side can be in cool shade and the other under a warm
                // lamp. Balance against the nearby paper. Keep a softer
                // response for notebook rulings than for printed text.
                const stroke = detail[i/4];
                // Reinforce pen strokes without darkening every grey grid line.
                const pen = notes ? Math.min(1,Math.max(0,(Math.abs(data[i+2]-data[i])-10)/30)) : 0;
                for (let ch=0;ch<3;ch++) {
                    const local = upper[p+ch+1]*(1-dy)+lower[p+ch+1]*dy;
                    const value = data[i+ch]*local*gain;
                    if (form) rgb[ch]=value;
                    else if (letter) data[i+ch] = Math.max(value*.48,value*1.35-83-stroke*.62);
                    else if (notes) data[i+ch] = value*1.1-20-stroke*.28-pen*Math.min(20,stroke*.6+6);
                    else data[i+ch] = sheet ? Math.max(value*.41,value*1.4-92-stroke*.78) : value*1.1-20-stroke*.28;
                }
                if (form) formPixel(data,i,rgb[0],rgb[1],rgb[2],stroke);
            } else {
                // Roll off the contrast in dark artwork to preserve detail in
                // photos and coloured inks. Don't treat these as black text.
                const contrast = Math.min(1,Math.max(0,5*(shade/ref-.74)));
                const highlight = output.glare ? Math.max(0, (shade-220)/35) : 0;
                const factor = (document ? gain*(1+boost*contrast) : (1+.67*(gain-1))*1.07) + highlight*.25;
                const offset = (document ? 245*boost*contrast+detail[i/4]*emphasis : 10) + highlight*72;
                const floor = document ? gain*minimum : 0;
                data[i] = Math.max(data[i]*red*floor,data[i]*red*factor-offset);
                data[i+1] = Math.max(data[i+1]*green*floor,data[i+1]*green*factor-offset);
                data[i+2] = Math.max(data[i+2]*blue*floor,data[i+2]*blue*factor-offset);
            }
        }
    }
    if (form) cleanPaper(output);
    // Sparse printed pages may have no continuous text baselines. Their
    // paper can still carry folds. Keep photos, cards and manual crops out.
    const paper = text || (letter && !curves && !mesh && !printed);
    output.crease = !!paper && liftCreases(output,reduceFold,form);
    if (fine) clarifyPrint(output,form);
    if (surface && paper && (form || !rules)) restoreSurface(output,form ? lighting : null);
    return output;
}
