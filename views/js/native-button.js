// Adds an "Advanced view" button on native listings. Anchors differ between 1.7 legacy, 1.7.7+/8 Symfony and 9 pages.
(function () {
  if (!window.srViewsNativeLink) return;
  function add() {
    if (document.getElementById('sr-views-native-btn')) return;
    var a = document.createElement('a');
    a.id = 'sr-views-native-btn';
    a.href = window.srViewsNativeLink;
    a.className = 'btn btn-primary';
    a.innerHTML = '<i class="material-icons" style="vertical-align:middle;font-size:18px">view_list</i> ';
    a.appendChild(document.createTextNode(window.srViewsNativeLabel || 'Advanced view'));
    var anchor = document.querySelector('.toolbar-icons .wrapper, #toolbar-nav, .page-head .page-head-tabs, .header-toolbar .toolbar-icons');
    if (anchor) {
      var sibling = anchor.querySelector('a.btn, button.btn');
      if (sibling) a.className = sibling.className.replace(/btn-outline-secondary|btn-default/g, 'btn-primary'); // same float/spacing as native buttons
      a.style.marginRight = '6px';
      if (sibling) sibling.parentNode.insertBefore(a, sibling);
      else anchor.insertBefore(a, anchor.firstChild);
    } else {
      a.style.cssText = 'position:fixed;right:20px;bottom:20px;z-index:1000';
      document.body.appendChild(a);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', add);
  else add();
})();
