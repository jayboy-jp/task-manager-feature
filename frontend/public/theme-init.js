// Apply theme and density before first paint so there is no flash. Dark is the default: only an explicit
// 'light' opts out, so a stored 'system' (an old value), garbage, or blocked storage all resolve to dark.
(function () {
  var light = false;
  try {
    light = localStorage.getItem('tf-theme') === 'light';
    if (localStorage.getItem('tf-density') === 'compact')
      document.documentElement.dataset.density = 'compact';
  } catch (e) {}
  var root = document.documentElement;
  root.classList.toggle('dark', !light);
  root.style.colorScheme = light ? 'light' : 'dark';
  document.querySelector('meta[name="theme-color"]').setAttribute('content', light ? '#1a3691' : '#0b1030');
})();
