(() => {
    const filter=document.getElementById('indicator-filter');
    const select=document.getElementById('indicator-select');
    const hint=document.getElementById('unit-hint');
    if (!filter||!select||!hint) return;
    const options=[...select.options].slice(1);
    const update=()=>{
        const term=filter.value.toLocaleLowerCase().trim();
        options.forEach(o=>o.hidden=o.value!==select.value && !String(o.dataset.search||'').toLocaleLowerCase().includes(term));
    };
    const unitHint=()=>{
        const unit=select.selectedOptions[0]?.dataset.unit;
        hint.textContent=unit?'字典建议单位：'+unit+'；请核对每份报告的实际单位后手工输入。':'按报告原文填写实际单位；无单位可填“无单位”，未知留空。';
        update();
    };
    filter.addEventListener('input',update);select.addEventListener('change',unitHint);unitHint();
})();
