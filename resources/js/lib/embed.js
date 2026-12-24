/** Code an agency pastes into its own website. The frame grows with the page inside it. */
export const embedCode = (link, title) =>
    `<iframe src="${link}?embed=1" title="${title}" style="width:100%;height:760px;border:0"></iframe>
<script>addEventListener('message',function(e){if(e.data&&e.data.travelsetuHeight)document.querySelectorAll('iframe').forEach(function(f){if(f.contentWindow===e.source)f.style.height=e.data.travelsetuHeight+'px'})})</script>`;
