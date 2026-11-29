import { Suspense } from "react"
import { Outlet } from "react-router-dom"
import PageLoader from "../components/PageLoader"
import PublicNavbar from "../components/public/PublicNavbar"
import Footer from "../components/public/Footer"

function PublicLayout() {
  return (
    <div className="d-flex flex-column min-vh-100">
      <PublicNavbar />

      <main className="flex-grow-1 d-flex">
        <Suspense fallback={<PageLoader />}>
          <Outlet />
        </Suspense>
      </main>

      <Footer />
    </div>
  )
}

export default PublicLayout