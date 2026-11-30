      </div><!-- /.container-fluid -->
    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

  <footer class="main-footer">
    <div class="float-right d-none d-sm-block">
      <b>SYNAPSE</b> v1.0
    </div>
    <strong>SYNAPSE &copy; 2024-2026.</strong> Todos los derechos reservados.
  </footer>

</div>
<!-- ./wrapper -->

<!-- AdminLTE App -->
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/js/adminlte.min.js"></script>
<!-- Toastr -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
<!-- SYNAPSE Spatial Command Controller -->
<script src="<?php echo defined('PUBLIC_URL_PREFIX') ? PUBLIC_URL_PREFIX : '/public'; ?>/assets/js/synapse_spatial.js?v=<?php echo file_exists(__DIR__ . '/../assets/js/synapse_spatial.js') ? filemtime(__DIR__ . '/../assets/js/synapse_spatial.js') : time(); ?>"></script>

<script>
$(function() {
  const modeToggle = $('#dark-mode-toggle');
  const icon = modeToggle.find('i');
  
  function updateIcon(theme) {
    if (theme === 'dark') {
      icon.removeClass('fa-moon').addClass('fa-sun');
    } else {
      icon.removeClass('fa-sun').addClass('fa-moon');
    }
  }

  // Initial icon state
  updateIcon(localStorage.getItem('theme') || 'light');

  modeToggle.on('click', function(e) {
    e.preventDefault();
    const isDark = $('body').hasClass('dark-mode');
    const newTheme = isDark ? 'light' : 'dark';
    
    if (newTheme === 'dark') {
      $('body').addClass('dark-mode');
      $('.main-header').removeClass('navbar-white navbar-light').addClass('navbar-dark navbar-primary');
    } else {
      $('body').removeClass('dark-mode');
      $('.main-header').removeClass('navbar-dark navbar-primary').addClass('navbar-white navbar-light');
    }
    
    localStorage.setItem('theme', newTheme);
    updateIcon(newTheme);
  });
});
</script>
</body>
</html>
