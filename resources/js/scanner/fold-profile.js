// Estimate a correction to one measured centreline, in a neighbourhood
// of seven strips. Work with differences so page position is irrelevant.
export function profileInput(values,i) {
    const features=[];
    for (const delta of [-3,-2,-1,1,2,3]) {
        const sample=values[i+delta]??values[i];
        features.push(Math.max(-2,Math.min(2,(sample-values[i])/4)));
    }
    return features;
}
