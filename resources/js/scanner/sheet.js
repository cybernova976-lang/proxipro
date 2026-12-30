// Positions in PDF points, measured from the bottom left. The preview
// uses the very same rectangles. No printed instructions or watermark.
export const a4 = [595.28,841.89];
export function faceBox(width,height,index,longSide) {
    const [w,h] = a4;
    const scale = Math.min(longSide*w/210/Math.max(width,height), (h/2-48)/height);
    const x = (w-width*scale)/2, y = h*(index===0 ? .75 : .25)-height*scale/2;
    return { x,y,width:width*scale,height:height*scale };
}
