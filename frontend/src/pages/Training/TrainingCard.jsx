import { Link } from "react-router-dom"
import { formatQuizScore } from "../../utils/quizScore"
import styles from "./Training.module.css"
import { isNewQuiz } from "./trainingUtils"

function TrainingCard({ quiz, token, showCategory = false }) {
  const questions = quiz.question_mode === "all" ? "tutte le domande" : `${quiz.question_mode} domande`

  return (
    <div className={styles.card}>
      <div className={styles.cardHeader}>
        {quiz.image && (
          <div className={styles.cardImageWrap}>
            <img src={quiz.image} alt="" className={styles.cardImage} loading="lazy" />
          </div>
        )}
        <div className={styles.cardHeaderText}>
          <div className={styles.tagRow}>
            {isNewQuiz(quiz) && <span className={styles.badgeNew}>Nuovo</span>}
            {showCategory && quiz.category && (
              <Link to={`/training/${quiz.category.slug}`} className={styles.categoryTag}>
                {quiz.category.name}
              </Link>
            )}
            {quiz.subcategory && <span className={styles.categoryTag}>{quiz.subcategory.name}</span>}
          </div>
          <h3 className={styles.cardTitle}>{quiz.title}</h3>
          <p className={styles.muted}>{quiz.description || "Quiz di allenamento"}</p>
          <small className={styles.muted}>
            {questions}
            {quiz.plays_count > 0 && <> · {quiz.plays_count} {quiz.plays_count === 1 ? "partita" : "partite"}</>}
          </small>
          {quiz.played && (
            <small className={styles.playedNote}>
              <i className="bi bi-check-circle-fill"></i> Già giocato · miglior punteggio {formatQuizScore(quiz.best_score)}
            </small>
          )}
        </div>
      </div>
      <div className="d-grid gap-2 mt-3">
        <Link to={`/training/play/${quiz.id}`} className="btn btn-primary">
          {quiz.played ? "Rigioca" : "Inizia training"}
        </Link>
        {token && quiz.leaderboard_visible && (
          <Link to={`/training/play/${quiz.id}/leaderboard`} className="btn btn-outline-warning">
            <i className="bi bi-trophy-fill"></i>
            Classifica
          </Link>
        )}
      </div>
    </div>
  )
}

export default TrainingCard
