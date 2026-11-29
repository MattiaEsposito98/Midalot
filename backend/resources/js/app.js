import './bootstrap';
import '~resources/scss/app.scss';
import '~icons/bootstrap-icons.scss';
import * as bootstrap from 'bootstrap';
import { generaMidalarioPdf } from './midalario-pdf';
import.meta.glob([
    '../img/**'
])

window.generaMidalarioPdf = generaMidalarioPdf;
// Per le pagine che aprono un popup da script (es. annuncio email del Midalario).
window.bootstrap = bootstrap;
