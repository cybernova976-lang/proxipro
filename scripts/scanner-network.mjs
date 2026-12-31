// Small deterministic, single-threaded learner. Only the rounded layers ship to browsers.
export function randomSource(seed) {
    return ()=>((seed=(Math.imul(seed,1664525)+1013904223)>>>0)/4294967296);
}

export function train(samples,{hidden,epochs,seed,classification=false}) {
    const random=randomSource(seed);
    const n=samples[0][0].length, stride=n+2;
    const w=Float64Array.from({length:stride*hidden+1},()=> (random()-.5)*Math.sqrt(4/n));
    const gradient=new Float64Array(w.length), mean=gradient.slice(), variance=gradient.slice();
    const activations=new Float64Array(hidden);
    let step=0;
    for (let epoch=0;epoch<epochs;epoch++) {
        const rate=.008/(1+epoch*.07);
        for (let i=samples.length-1;i>0;i--) {
            const j=Math.floor(random()*(i+1));
            [samples[i],samples[j]]=[samples[j],samples[i]];
        }
        for (let i=0;i<samples.length;i++) {
            const [features,target]=samples[i];
            let y=w[0];
            for (let h=0,p=1;h<hidden;h++,p+=stride) {
                let z=w[p];
                for (let k=0;k<n;k++) z+=features[k]*w[p+1+k];
                activations[h]=Math.tanh(z);
                y+=activations[h]*w[p+n+1];
            }
            const error=(classification ? 1/(1+Math.exp(-y)) : y)-target;
            gradient[0]+=error;
            for (let h=0,p=1;h<hidden;h++,p+=stride) {
                const a=activations[h], d=error*w[p+n+1]*(1-a*a);
                gradient[p]+=d;
                for (let k=0;k<n;k++) gradient[p+1+k]+=d*features[k];
                gradient[p+n+1]+=error*a;
            }
            if ((i+1)%64 && i+1<samples.length) continue;
            step++;
            const scale=rate*Math.sqrt(1-.999**step)/(1-.9**step);
            for (let j=0;j<w.length;j++) {
                const g=gradient[j]/(i%64+1);
                mean[j]=.9*mean[j]+.1*g;
                variance[j]=.999*variance[j]+.001*g*g;
                w[j]-=scale*mean[j]/(Math.sqrt(variance[j])+1e-8);
                gradient[j]=0;
            }
        }
    }
    const rows=[];
    for (let p=1;p<w.length;p+=stride) rows.push(Array.from(w.slice(p,p+stride),x=>+x.toFixed(5)));
    return {bias:+w[0].toFixed(5),rows};
}
