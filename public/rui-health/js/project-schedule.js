(() => {
    const form=document.getElementById('schedule-form');
    if(form){
        const mode=document.getElementById('schedule-mode');
        const count=document.getElementById('planned-count');
        const interval=document.getElementById('interval-days');
        const first=document.getElementById('first-date');
        const time=document.getElementById('first-time');
        const box=document.getElementById('custom-sessions');
        let slots=[];
        try{slots=JSON.parse(form.dataset.sessions||'[]');}catch{}
        const size=()=>Math.min(100,Math.max(1,Number.parseInt(count?.value||1,10)||1));
        const take=()=>{if(!box)return;[...box.querySelectorAll('.session-row')].forEach((row,i)=>{slots[i]={date:row.querySelector('input[type=date]').value,time:row.querySelector('input[type=time]').value};});};
        const render=()=>{
            if(!box||!count)return;
            take();box.replaceChildren();
            for(let i=0;i<size();i++){
                let row=document.createElement('div');row.className='session-row';
                const title=document.createElement('strong');title.textContent='第 '+(i+1)+' 次';
                let date=document.createElement('input');date.type='date';date.name='sessions['+i+'][date]';date.value=slots[i]?.date||'';date.setAttribute('aria-label','第'+(i+1)+'次日期');
                let clock=document.createElement('input');clock.type='time';clock.name='sessions['+i+'][time]';clock.value=slots[i]?.time||'';clock.setAttribute('aria-label','第'+(i+1)+'次时间');
                row.append(title,date,clock);box.append(row);
            }
        };
        const preview=()=>{
            const p=document.getElementById('fixed-preview');
            if(!p)return;p.replaceChildren();
            const n=Number(interval.value),d=first.value;
            if(!d||!Number.isInteger(n)||n<1||n>3650){p.textContent='填写首次日期、次数及间隔后预览。';return;}
            for(let i=0;i<size();i++){
                const date=new Date(d+'T00:00:00Z');date.setUTCDate(date.getUTCDate()+i*n);
                if(!Number.isFinite(date.getTime())||date.getUTCFullYear()>2099){p.textContent='排期超出支持日期范围，请调整。';return;}
                const row=document.createElement('div');row.textContent='第 '+(i+1)+' 次　'+date.toISOString().slice(0,10)+' '+(time?.value||'');p.append(row);
            }
        };
        const toggle=()=>{
            if(count&&box)render();
            const fixed=mode.value==='fixed';
            form.querySelectorAll('[data-mode]').forEach(el=>{
                const active=el.dataset.mode===mode.value;el.hidden=!active;
                el.querySelectorAll('input,select,textarea').forEach(x=>x.disabled=!active);
            });
            interval.required=fixed;
            if(first)first.required=fixed;
            preview();
        };
        mode?.addEventListener('change',toggle);
        count?.addEventListener('input',toggle);
        [interval,first,time].filter(Boolean).forEach(el=>el.addEventListener('input',preview));
        toggle();
    }
    const action=document.getElementById('status-action');
    const resume=document.getElementById('resume-area');
    if(action&&resume){
        const toggle=()=>{const active=action.value==='resume';resume.hidden=!active;resume.querySelectorAll('input').forEach(el=>el.disabled=!active);};
        action.addEventListener('change',toggle);toggle();
    }
})();
