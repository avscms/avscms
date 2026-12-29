var timers  = new Array;
var images  = new Array;
function changeThumb( id, url )
{
        document.getElementById(id).src = url;
}
function thumb_path( vid ) {
	var index = parseInt( (vid - 1) / max_thumb_folders );
	var tmb_folder = 'tmb';
	if ( index !== 0 ) {
		tmb_folder = 'tmb'+ index;
	}
	var path = base_url + '/media/videos/' + tmb_folder;
    return path;
}
$(document).ready(function() {
	
	$("body").on('mouseenter', "[id*='playvthumb_']", function(event) {
        const poster = this.tagName === 'IMG' ? this : this.querySelector('img');
        if (poster && poster.src && new URL(poster.src).origin !== location.origin) return;
		var img = $(this).find('img:first');
		if (!img.hasClass("img-private")) {			
			var image_id    = $(this).attr("id");
			var id_split    = image_id.split('_');
			var video_id    = id_split[1];
			var video 		= $('<video style="width:100%; height:100%; position:absolute; top:0; left:0;" class="img-fluid" muted autoplay loop>');
			var content 	= '<source type="video/webm" src="'+thumb_path(video_id) + '/' + video_id + '/video.webm"></source>';
				content		= content + '<source type="video/mp4" src="'+thumb_path(video_id) + '/' + video_id + '/video.mp4"></source>';
				$(video).append(content);
				$(video).hide();
				var vloader = $('<span class="vloader">');
				var target = $(this).find('img:first');
				$(target).after($(video));$(video).after($(vloader));
				$( ".vloader" ).animate({ width: '100%',}, 2000, function() {$( ".vloader" ).fadeOut();});
				$("#thumbPlayer").css('visibility','visible');

				var vid = $(video)[0];
				vid.load();
				vid.oncanplay = function(){
					vid.play();
				};
				$(vid).on('play', function() {
					$(video).fadeIn(); 
				});
		}
	});
	$("body").on('mouseleave', "[id*='playvthumb_']", function(event) {
        const poster = this.tagName === 'IMG' ? this : this.querySelector('img');
        if (poster && poster.src && new URL(poster.src).origin !== location.origin) return;
		var target = $(this).find('video');
		var img = $(this).find('img:first');
		$(target).remove();$(this).find('.vloader').remove(); $(img).show(); 
	});
	
    $("body").on('mouseover', "img[id*='rotate_']", function(event) {
        const poster = this.tagName === 'IMG' ? this : this.querySelector('img');
        if (poster && poster.src && new URL(poster.src).origin !== location.origin) return;
        var image_id    = $(this).attr("id");
        var id_split    = image_id.split('_');
        var video_id    = id_split[1];
		var thumbs		= id_split[2];
		if (typeof thumbs == "undefined") {
			thumbs = 20;
		}
		
        for ( var i=1; i<=thumbs; i++ ) {
            var image_url = thumb_path(video_id) + '/' + video_id + '/' + i + '.jpg';
            images[i]     = new Image();
            images[i].src = image_url;
        }
        for ( var i=1; i<=thumbs; i++ ) {
            timers[i] = setTimeout("changeThumb('" + image_id + "','" + thumb_path(video_id) + '/' + video_id + '/' + i + '.jpg' + "')", i*50*10);
        }
    }).on('mouseout', "img[id*='rotate_']", function(event) {
        const poster = this.tagName === 'IMG' ? this : this.querySelector('img');
        if (poster && poster.src && new URL(poster.src).origin !== location.origin) return;
        var image_id    = $(this).attr("id");
        var id_split    = image_id.split('_');
        var video_id    = id_split[1];
		var thumbs		= id_split[2];
		var def_thumb = id_split[3];		
		if (typeof thumbs == "undefined") {
			thumbs = 20;
		}

        for ( var i=1; i<=thumbs; i++ ) {
            if ( typeof timers[i] == "number" ) {
                clearTimeout(timers[i]);
            }
        }
		if ( $.isNumeric(def_thumb) )
			$(this).attr('src', thumb_path(video_id) + '/' + video_id + '/' + def_thumb + '.jpg');
		else
			$(this).attr('src', thumb_path(video_id) + '/' + video_id + '/1.jpg');
    });
});
$(document).ready(function() {
    // Use the resolved poster directory, including the original ID and CDN.
    const timers = new WeakMap();
    $('body').on('mouseenter','img[id^="rotate_"],[id^="playvthumb_"]',function(){
        const preview=this.tagName!=='IMG';
        const img=preview?this.querySelector('img'):this;
        if (!img || img.classList.contains('img-private') || timers.has(this)) return;
        const original=img.src, base=new URL('.',original).href;
        if(new URL(base).origin===location.origin)return;
        if (!base.startsWith('https://') || !original.match(/\/[0-9]+\.jpg(\?.*)?$/)) return;
        const count=Number(this.id.split('_')[2]);
        const state={img,original};
        if(preview){
            const clip=document.createElement('video');
            clip.muted=true;clip.loop=true;clip.playsInline=true;clip.autoplay=true;
            clip.style.cssText='position:absolute;inset:0;width:100%;height:100%;object-fit:contain';
            for(const ext of ['webm','mp4']){
                const src=document.createElement('source');src.src=base+'video.'+ext;clip.appendChild(src);
            }
            this.appendChild(clip);state.clip=clip;
        } else if(count>1 && count<=255){
            let i=0;state.timer=setInterval(()=>{img.src=base+(i++%count+1)+'.jpg';},550);
        }
        timers.set(this,state);
    }).on('mouseleave','img[id^="rotate_"],[id^="playvthumb_"]',function(){
        const state=timers.get(this);if(!state)return;
        if(state.timer){clearInterval(state.timer);state.img.src=state.original;}
        if(state.clip){state.clip.pause();state.clip.remove();}
        timers.delete(this);
    });
});
