import { CommonModule } from '@angular/common';
import { Component, OnInit, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import {
  ApiService,
  ForestPlotSummary,
  HealthResponse,
  ModelMetricsResponse,
  PredictionRecord,
  PredictionResponse,
  UserProfile,
} from './api.service';
import {
  COVER_TYPES,
  SAMPLE_VALUES,
  SOIL_TYPES,
  TERRAIN_FEATURES,
  WILDERNESS_AREAS,
  validateFeatures,
} from './feature-schema';

type Tab = 'predict' | 'catalog' | 'history' | 'system';

@Component({
  selector: 'fc-root',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './app.html',
  styleUrl: './app.css',
})
export class AppComponent implements OnInit {
  private readonly api = inject(ApiService);

  readonly terrainFeatures = TERRAIN_FEATURES;
  readonly wildernessAreas = WILDERNESS_AREAS;
  readonly soilTypes = SOIL_TYPES;
  readonly coverTypes = COVER_TYPES;
  readonly coverTypeKeys = [1, 2, 3, 4, 5, 6, 7];

  activeTab: Tab = 'predict';
  values: Record<string, number> = { ...SAMPLE_VALUES };

  health: HealthResponse | null = null;
  metrics: ModelMetricsResponse | null = null;
  plots: ForestPlotSummary[] = [];
  selectedCoverFilter = 0;
  predictions: PredictionRecord[] = [];
  result: PredictionResponse | null = null;

  user: UserProfile | null = null;
  authMode: 'login' | 'register' = 'login';
  authName = '';
  authEmail = '';
  authPassword = '';
  showAuthModal = false;
  authError = '';
  authBusy = false;

  busy = false;
  errorMessage = '';
  statusNote = '';

  ngOnInit(): void {
    this.refreshHealth();
    this.loadPlots();
    this.loadMetrics();
    if (this.api.getToken()) {
      this.api.me().subscribe({
        next: ({ user }) => {
          this.user = user;
          this.loadHistory();
        },
        error: () => {
          this.api.setToken(null);
          this.loadHistory();
        },
      });
    } else {
      this.loadHistory();
    }
  }

  setTab(tab: Tab): void {
    this.activeTab = tab;
    if (tab === 'history') this.loadHistory();
    if (tab === 'system') {
      this.refreshHealth();
      this.loadMetrics();
    }
  }

  refreshHealth(): void {
    this.api.getHealth().subscribe({
      next: (h) => (this.health = h),
      error: () => (this.health = null),
    });
  }

  loadMetrics(): void {
    this.api.getMetrics().subscribe({
      next: (m) => (this.metrics = m),
      error: () => (this.metrics = null),
    });
  }

  loadPlots(): void {
    const filter = this.selectedCoverFilter > 0 ? this.selectedCoverFilter : undefined;
    this.api.listPlots(filter).subscribe({
      next: ({ plots }) => (this.plots = plots),
      error: () => (this.plots = []),
    });
  }

  loadPlotIntoForm(plot: ForestPlotSummary): void {
    this.statusNote = '';
    this.api.getPlot(plot.id).subscribe({
      next: ({ plot: detail }) => {
        this.values = { ...detail.features };
        this.result = null;
        this.errorMessage = '';
        this.statusNote = `Loaded ${detail.code} (${detail.title}) into predictor.`;
        this.activeTab = 'predict';
      },
      error: () => {
        this.errorMessage = `Unable to load plot ${plot.code}.`;
      },
    });
  }

  loadHistory(): void {
    const scope = this.user ? 'mine' : 'all';
    this.api.listPredictions(scope).subscribe({
      next: ({ predictions }) => (this.predictions = predictions),
      error: () => (this.predictions = []),
    });
  }

  deleteHistoryItem(record: PredictionRecord): void {
    if (!this.user) return;
    this.api.deletePrediction(record.id).subscribe({
      next: () => this.loadHistory(),
      error: () => (this.errorMessage = 'Could not delete prediction record.'),
    });
  }

  setWilderness(key: string): void {
    for (const area of this.wildernessAreas) {
      this.values[area.key] = Number(area.key === key);
    }
  }

  setSoil(key: string): void {
    for (const soil of this.soilTypes) {
      this.values[soil.key] = Number(soil.key === key);
    }
  }

  get selectedWilderness(): string {
    return this.wildernessAreas.find((a) => this.values[a.key] === 1)?.key ?? '';
  }

  get selectedSoil(): string {
    return this.soilTypes.find((s) => this.values[s.key] === 1)?.key ?? '';
  }

  get probabilityRows(): Array<{ id: number; label: string; value: number }> {
    if (!this.result) return [];
    return Object.entries(this.result.probabilities)
      .map(([id, value]) => ({ id: Number(id), label: this.coverTypes[Number(id)] ?? `Class ${id}`, value }))
      .sort((a, b) => b.value - a.value);
  }

  loadSample(): void {
    this.values = { ...SAMPLE_VALUES };
    this.result = null;
    this.errorMessage = '';
    this.statusNote = 'Loaded public UCI Covertype observation #1.';
  }

  predict(): void {
    this.errorMessage = '';
    this.statusNote = '';
    const validationErrors = validateFeatures(this.values);
    if (validationErrors.length > 0) {
      this.errorMessage = validationErrors.join(' ');
      return;
    }

    this.busy = true;
    this.result = null;
    this.api.predict(this.values).subscribe({
      next: (res) => {
        this.result = res;
        this.busy = false;
        this.loadHistory();
      },
      error: (err: { error?: { details?: string[]; error?: string } }) => {
        this.errorMessage =
          err.error?.details?.join(' ') ?? err.error?.error ?? 'Prediction request failed via PHP backend.';
        this.busy = false;
      },
    });
  }

  openAuth(mode: 'login' | 'register'): void {
    this.authMode = mode;
    this.authError = '';
    this.showAuthModal = true;
  }

  submitAuth(): void {
    this.authError = '';
    this.authBusy = true;
    const req =
      this.authMode === 'login'
        ? this.api.login(this.authEmail, this.authPassword)
        : this.api.register(this.authName, this.authEmail, this.authPassword);

    req.subscribe({
      next: ({ token, user }) => {
        this.api.setToken(token);
        this.user = user;
        this.authPassword = '';
        this.authBusy = false;
        this.showAuthModal = false;
        this.loadHistory();
      },
      error: (err: { error?: { error?: string; details?: string[] } }) => {
        this.authError = err.error?.details?.join(' ') ?? err.error?.error ?? 'Authentication failed.';
        this.authBusy = false;
      },
    });
  }

  logout(): void {
    this.api.setToken(null);
    this.user = null;
    this.loadHistory();
  }
}
