// Mostrato mentre si scarica il codice di una pagina (le pagine si caricano solo quando servono).
// L'altezza minima evita che il footer salti su e giu' durante il caricamento.
export default function PageLoader() {
  return (
    <div className="w-100 d-flex justify-content-center align-items-center" style={{ minHeight: "60vh" }} role="status">
      <div className="spinner-border text-warning" aria-hidden="true"></div>
      <span className="visually-hidden">Caricamento...</span>
    </div>
  )
}
