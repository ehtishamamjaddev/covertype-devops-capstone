"""Generate publication-quality vector/PNG figures for the IEEE journal manuscript."""

from __future__ import annotations

import json
from pathlib import Path

import matplotlib.pyplot as plt
import matplotlib.patches as mpatches

ROOT = Path(__file__).resolve().parents[1]
FIG_DIR = Path(__file__).resolve().parent / "figures"
STATS_PATH = ROOT / "dataset" / "dataset_stats.json"
METRICS_PATH = ROOT / "dataset" / "model-metrics.json"


def plot_class_distribution() -> None:
    stats = json.loads(STATS_PATH.read_text(encoding="utf-8"))
    labels = [f"{k}: {stats['classes'][k]}" for k in sorted(stats["class_counts"], key=int)]
    counts = [stats["class_counts"][k] for k in sorted(stats["class_counts"], key=int)]
    total = sum(counts)
    pcts = [c / total * 100 for c in counts]

    fig, ax = plt.subplots(figsize=(6.8, 3.6))
    bars = ax.barh(labels[::-1], counts[::-1], color="#245b38", edgecolor="#1a281d", linewidth=0.5)
    for bar, count, pct in zip(bars, counts[::-1], pcts[::-1]):
        ax.text(
            count + 4000,
            bar.get_y() + bar.get_height() / 2,
            f"{count:,} ({pct:.1f}%)",
            va="center",
            fontsize=8,
            color="#1a281d",
        )
    ax.set_xlabel("Number of 30 m × 30 m Map Cells", fontsize=9)
    ax.set_title("UCI Covertype Class Distribution (N = 581,012)", fontsize=10.5, fontweight="bold")
    ax.set_xlim(0, max(counts) * 1.24)
    ax.grid(axis="x", linestyle="--", alpha=0.45)
    ax.spines[["top", "right"]].set_visible(False)
    plt.tight_layout()
    fig.savefig(FIG_DIR / "class_distribution.pdf")
    fig.savefig(FIG_DIR / "class_distribution.png", dpi=300)
    plt.close(fig)


def plot_model_comparison() -> None:
    metrics = json.loads(METRICS_PATH.read_text(encoding="utf-8"))
    comp = metrics["comparison"]
    model_names = ["Logistic Regression\n(Baseline, 60k train)", "Histogram Gradient\nBoosting (464.8k train)"]
    metric_keys = ["accuracy", "balanced_accuracy", "macro_f1", "weighted_f1"]
    metric_labels = ["Accuracy", "Balanced Acc.", "Macro F1", "Weighted F1"]
    colors = ["#245b38", "#4d8b63", "#8cb698", "#d29922"]

    x = [0, 1]
    width = 0.18
    fig, ax = plt.subplots(figsize=(6.6, 3.5))
    for i, (key, lbl, color) in enumerate(zip(metric_keys, metric_labels, colors)):
        offsets = [pos + (i - 1.5) * width for pos in x]
        vals = [row[key] for row in comp]
        bars = ax.bar(offsets, vals, width, label=lbl, color=color, edgecolor="#1a281d", linewidth=0.4)
        for bar, v in zip(bars, vals):
            ax.text(
                bar.get_x() + bar.get_width() / 2,
                v + 0.015,
                f"{v:.3f}",
                ha="center",
                va="bottom",
                fontsize=7.2,
                fontweight="bold",
            )

    ax.set_ylim(0, 1.06)
    ax.set_xticks(x)
    ax.set_xticklabels(model_names, fontsize=9)
    ax.set_ylabel("Holdout Score (N = 116,203)", fontsize=9)
    ax.set_title("Holdout Classification Performance Comparison", fontsize=10.5, fontweight="bold")
    ax.legend(ncol=4, fontsize=7.8, loc="upper center", bbox_to_anchor=(0.5, -0.15), frameon=False)
    ax.grid(axis="y", linestyle="--", alpha=0.45)
    ax.spines[["top", "right"]].set_visible(False)
    plt.tight_layout()
    fig.savefig(FIG_DIR / "model_comparison.pdf", bbox_inches="tight")
    fig.savefig(FIG_DIR / "model_comparison.png", dpi=300, bbox_inches="tight")
    plt.close(fig)


def plot_architecture_diagram() -> None:
    fig, ax = plt.subplots(figsize=(8.6, 4.0))
    ax.set_xlim(0, 11.4)
    ax.set_ylim(0, 4.8)
    ax.axis("off")

    def box(x, y, w, h, title, subtitle, fc, ec="#1a281d"):
        rect = mpatches.FancyBboxPatch(
            (x, y), w, h,
            boxstyle="round,pad=0.06,rounding_size=0.14",
            linewidth=1.1, edgecolor=ec, facecolor=fc,
        )
        ax.add_patch(rect)
        ax.text(x + w / 2, y + h * 0.66, title, ha="center", va="center", fontsize=8.0, fontweight="bold", color="#1a281d")
        ax.text(x + w / 2, y + h * 0.30, subtitle, ha="center", va="center", fontsize=6.6, color="#314136")

    def arrow(x1, y1, x2, y2, label=""):
        ax.annotate("", xy=(x2, y2), xytext=(x1, y1),
                    arrowprops=dict(arrowstyle="->", lw=1.25, color="#245b38"))
        if label:
            ax.text(
                (x1 + x2) / 2, (y1 + y2) / 2 + (0.20 if y1 == y2 else 0.0),
                label, ha="center", va="center", fontsize=6.2, color="#245b38", fontweight="bold",
                bbox=dict(boxstyle="round,pad=0.14", facecolor="#ffffff", edgecolor="none", alpha=0.92),
            )

    bg = mpatches.FancyBboxPatch(
        (0.25, 2.25), 10.9, 2.25,
        boxstyle="round,pad=0.05,rounding_size=0.16",
        linewidth=1.0, linestyle="--", edgecolor="#245b38", facecolor="#f4f8f5",
    )
    ax.add_patch(bg)
    ax.text(5.7, 4.25, "Docker Compose Bridge Network (covertype-net) — AWS EC2 Ready & Managed by Ansible",
            ha="center", va="center", fontsize=8.2, fontweight="bold", color="#245b38")

    box(0.55, 2.60, 1.85, 1.25, "Client Browser", "HTTP :80 / :8080\nCORS & SPA", "#ffffff")
    box(3.10, 2.60, 2.20, 1.25, "frontend (74 MB)", "Angular 22 + Nginx\nReverse proxy /api", "#dceadf")
    box(6.00, 2.60, 2.30, 1.25, "backend-php (720 MB)", "PHP 8.3 + Apache\nAuth, Catalog, SQLite", "#dceadf")
    box(9.00, 2.60, 1.90, 1.25, "ml-service (698 MB)", "Python 3.12 + Flask\nGunicorn + HGB v1.0", "#dceadf")

    arrow(2.47, 3.22, 3.03, 3.22, "HTTP")
    arrow(5.37, 3.22, 5.93, 3.22, "/api/*")
    arrow(8.37, 3.22, 8.93, 3.22, "JSON")

    box(0.55, 0.45, 2.20, 1.12, "GitHub Repo (v1.0.0)", "main / develop / feature/*\nDataset + Code + Paper", "#ebf0e6")
    box(3.20, 0.45, 2.25, 1.12, "Decoupled CI (1 & 2)", "backend-ci.yml (PHP/ML)\nfrontend-ci.yml (Angular)", "#fef5e3")
    box(5.90, 0.45, 2.40, 1.12, "Combined E2E Gate", "integration-e2e.yml\n9/9 Live Compose Tests", "#fef5e3")
    box(8.80, 0.45, 2.10, 1.12, "Ansible Control", "community.docker\ncurl, htop, net-tools", "#e6eef8")

    arrow(2.82, 1.01, 3.13, 1.01)
    arrow(5.52, 1.01, 5.83, 1.01)
    arrow(7.10, 1.64, 7.10, 2.18, "Release Gate")
    arrow(9.85, 1.64, 9.85, 2.18, "Idempotent")

    plt.tight_layout()
    fig.savefig(FIG_DIR / "architecture_pipeline.pdf", bbox_inches="tight")
    fig.savefig(FIG_DIR / "architecture_pipeline.png", dpi=300, bbox_inches="tight")
    plt.close(fig)


def main() -> None:
    FIG_DIR.mkdir(parents=True, exist_ok=True)
    plot_class_distribution()
    plot_model_comparison()
    plot_architecture_diagram()
    print(f"Generated 3 PDF+PNG figures in {FIG_DIR}")


if __name__ == "__main__":
    main()
