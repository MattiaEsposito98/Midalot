import { Suspense } from "react"
import { Outlet } from "react-router-dom"
import PageLoader from "../components/PageLoader"
import { useAuth } from "../context/useAuth"
import PublicNavbar from "../components/public/PublicNavbar"
import PrivateNavbar from "../components/private/PrivateNavbar"
import Footer from "../components/public/Footer"

function TrainingLayout() {
  const { token } = useAuth()

  return (
    <div className="d-flex flex-column min-vh-100">
      {token ? <PrivateNavbar /> : <PublicNavbar />}

      <main className="flex-grow-1">
        <Suspense fallback={<PageLoader />}>
          <Outlet />
        </Suspense>
      </main>

      {!token && <Footer />}
    </div>
  )
}

export default TrainingLayout
