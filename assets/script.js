document.addEventListener("DOMContentLoaded", function(){
  document.querySelectorAll(".tcm-swiper").forEach(function(el){
    var perDesktop = parseInt(el.getAttribute("data-per-desktop")) || 4;
    var perTablet  = parseInt(el.getAttribute("data-per-tablet")) || 2;
    var autoplay   = (el.getAttribute("data-autoplay") !== "false");

    new Swiper(el, {
      slidesPerView: 1,
      spaceBetween: 24,
      loop: true,
      autoplay: autoplay ? { delay: 4000 } : false,
      breakpoints: {
        640: { slidesPerView: 1 },
        768: { slidesPerView: perTablet },
        1024:{ slidesPerView: Math.max(2, perTablet) },
        1280:{ slidesPerView: perDesktop }
      }
    });
  });
});