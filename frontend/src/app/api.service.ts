import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../environments/environment';

export interface UserProfile {
  id: number;
  name: string;
  email: string;
  role: string;
  created_at: string;
}

export interface AuthResponse {
  token: string;
  user: UserProfile;
}

export interface HealthResponse {
  status: string;
  service: string;
  php_version: string;
  database: string;
  model_loaded: boolean;
  ml_service?: {
    status?: string;
    model_name?: string;
    model_version?: string;
  };
}

export interface ForestPlotSummary {
  id: number;
  code: string;
  title: string;
  wilderness_name: string;
  cover_type_id: number;
  cover_type_name: string;
  elevation: number;
  aspect: number;
  slope: number;
  notes: string;
}

export interface ForestPlotDetail extends ForestPlotSummary {
  features: Record<string, number>;
}

export interface PredictionResponse {
  prediction: { id: number; name: string };
  probabilities: Record<string, number>;
  model: string;
  model_version?: string;
  record_id?: number;
  saved_by?: string;
  created_at?: string;
  orchestrated_by?: string;
  disclaimer: string;
}

export interface PredictionRecord {
  id: number;
  user_id: number | null;
  predicted_class_id: number;
  predicted_class_name: string;
  confidence: number;
  model_name: string;
  model_version: string;
  elevation: number;
  wilderness_area: number;
  soil_type: number;
  created_at: string;
}

export interface ModelMetricsResponse {
  model: string;
  model_version: string;
  split: string;
  training_rows: number;
  holdout_rows: number;
  features: number;
  accuracy: number;
  balanced_accuracy: number;
  macro_f1: number;
  weighted_f1: number;
  comparison?: Array<{
    model: string;
    training_rows: number;
    fit_seconds: number;
    accuracy: number;
    balanced_accuracy: number;
    macro_f1: number;
    weighted_f1: number;
  }>;
}

const TOKEN_KEY = 'covertype_auth_token';

@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  private readonly base = environment.apiBaseUrl;

  getToken(): string | null {
    return typeof localStorage !== 'undefined' ? localStorage.getItem(TOKEN_KEY) : null;
  }

  setToken(token: string | null): void {
    if (typeof localStorage === 'undefined') return;
    if (token) {
      localStorage.setItem(TOKEN_KEY, token);
    } else {
      localStorage.removeItem(TOKEN_KEY);
    }
  }

  private authHeaders(): HttpHeaders {
    const token = this.getToken();
    return token ? new HttpHeaders({ Authorization: `Bearer ${token}` }) : new HttpHeaders();
  }

  getHealth(): Observable<HealthResponse> {
    return this.http.get<HealthResponse>(`${this.base}/health`);
  }

  getMetrics(): Observable<ModelMetricsResponse> {
    return this.http.get<ModelMetricsResponse>(`${this.base}/metrics`);
  }

  register(name: string, email: string, password: string): Observable<AuthResponse> {
    return this.http.post<AuthResponse>(`${this.base}/auth/register`, { name, email, password });
  }

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http.post<AuthResponse>(`${this.base}/auth/login`, { email, password });
  }

  me(): Observable<{ user: UserProfile }> {
    return this.http.get<{ user: UserProfile }>(`${this.base}/auth/me`, { headers: this.authHeaders() });
  }

  listPlots(coverType?: number): Observable<{ plots: ForestPlotSummary[]; count: number }> {
    const suffix = coverType ? `?cover_type=${coverType}` : '';
    return this.http.get<{ plots: ForestPlotSummary[]; count: number }>(`${this.base}/plots${suffix}`);
  }

  getPlot(id: number): Observable<{ plot: ForestPlotDetail }> {
    return this.http.get<{ plot: ForestPlotDetail }>(`${this.base}/plots/${id}`);
  }

  predict(features: Record<string, number>): Observable<PredictionResponse> {
    return this.http.post<PredictionResponse>(`${this.base}/predict`, features, { headers: this.authHeaders() });
  }

  listPredictions(scope: 'mine' | 'all' = 'all'): Observable<{ predictions: PredictionRecord[]; count: number }> {
    return this.http.get<{ predictions: PredictionRecord[]; count: number }>(
      `${this.base}/predictions?scope=${scope}`,
      { headers: this.authHeaders() }
    );
  }

  deletePrediction(id: number): Observable<{ deleted: boolean; id: number }> {
    return this.http.delete<{ deleted: boolean; id: number }>(`${this.base}/predictions/${id}`, {
      headers: this.authHeaders(),
    });
  }
}
