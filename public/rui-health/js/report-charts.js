(() => {
    const render=(c)=>{
        let pts;
        try {pts=JSON.parse(c.dataset.points||'[]');} catch {return;}
        if(pts.length<2) return;
        const ctx=c.getContext('2d');
        if(!ctx) return;
        const w=580,h=200,m={l:76,r:26,t:24,b:37};
        c.width=w;c.height=h;
        let vals=pts.map(p=>BigInt(p.scaled));
        let lo=vals.reduce((a,b)=>a<b?a:b),hi=vals.reduce((a,b)=>a>b?a:b);
        const dates=pts.map(p=>Date.parse(p.date+'T00:00:00Z'));
        const dx=dates[dates.length-1]-dates[0];
        const px=(i)=>m.l+(w-m.l-m.r)*(dx?(dates[i]-dates[0])/dx:0.5);
        const py=(v)=>m.t+(h-m.t-m.b)*(hi===lo?0.5:1-Number(v-lo)/Number(hi-lo));
        ctx.clearRect(0,0,w,h);ctx.font='12px Arial, sans-serif';
        ctx.strokeStyle='#dce7e2';ctx.fillStyle='#52645c';
        [0,0.5,1].forEach(f=>{const y=m.t+f*(h-m.t-m.b);ctx.beginPath();ctx.moveTo(m.l,y);ctx.lineTo(w-m.r,y);ctx.stroke();});
        ctx.textAlign='right';ctx.textBaseline='middle';
        const maxLabel=pts[vals.indexOf(hi)].label,minLabel=pts[vals.indexOf(lo)].label;
        ctx.fillText(maxLabel,m.l-7,hi===lo?py(hi):m.t);
        if(hi!==lo) ctx.fillText(minLabel,m.l-7,h-m.b);
        ctx.strokeStyle='#28775e';ctx.lineWidth=2.4;ctx.beginPath();
        pts.forEach((p,i)=>{if(i) ctx.lineTo(px(i),py(vals[i]));else ctx.moveTo(px(i),py(vals[i]));});ctx.stroke();
        pts.forEach((p,i)=>{
            ctx.beginPath();ctx.arc(px(i),py(vals[i]),4,0,Math.PI*2);ctx.fillStyle='#28775e';ctx.fill();
        });
        ctx.fillStyle='#52645c';ctx.textAlign='left';ctx.textBaseline='top';
        ctx.fillText(pts[0].date,m.l,h-m.b+10);ctx.textAlign='right';
        ctx.fillText(pts[pts.length-1].date,w-m.r,h-m.b+10);
    };
    document.querySelectorAll('canvas.health-trend').forEach(render);
})();
