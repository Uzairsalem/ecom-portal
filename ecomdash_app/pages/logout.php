<?php
if (is_post()) { logout(); flash('info', 'You have been signed out.'); }
redirect('login');
