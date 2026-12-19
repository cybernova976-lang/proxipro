export function removeBand(ctx,source,{axis,pos,count,width,height}) {
    const horizontal=axis==='y',x=horizontal?0:pos,y=horizontal?pos:0;
    if(pos>0) ctx.drawImage(source,0,0,x||width,y||height,0,0,x||width,y||height);
    if(width>x && height>y) ctx.drawImage(source,x+(horizontal?0:count),y+(horizontal?count:0),
        width-x,height-y,x,y,width-x,height-y);
}
export function framePhoto(ctx,source,{radius,rim,shadow,color,pad,paper}) {
    const {width:w,height:h}=source;
    if(paper) {
        ctx.fillStyle=paper;
        ctx.fillRect(0,0,ctx.canvas.width,ctx.canvas.height);
    }
    ctx.save();
    ctx.translate(pad,pad);
    radius=Math.min(radius,w/2,h/2);
    const edge=new Path2D(),body=new Path2D();
    edge.roundRect(-rim,-rim,w+rim*2,h+rim*2,radius+rim);
    body.roundRect(0,0,w,h,radius);
    if(shadow) {
        ctx.save();
        ctx.shadowColor='#17203470';ctx.shadowOffsetY=shadow*.5;ctx.shadowBlur=shadow;
        ctx.fill(edge);
        ctx.restore();
        ctx.globalCompositeOperation='destination-out';ctx.fill(edge);
        ctx.globalCompositeOperation='source-over';
    }
    if(rim) {
        edge.addPath(body);
        ctx.fillStyle=color;
        ctx.fill(edge,'evenodd');
    }
    ctx.clip(body);
    if(paper) { ctx.fillStyle=paper;ctx.fillRect(0,0,w,h); }
    ctx.drawImage(source,0,0);
    ctx.restore();
}
