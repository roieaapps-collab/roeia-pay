export interface Payment {
  id: string;
  gateway: string;
  amount: number;
  currency: string;
  status: 'pending' | 'paid' | 'failed' | 'refunded';
  redirect_url: string | null;
  order_id: string | null;
  raw: Record<string, unknown>;
  isPaid(): boolean;
  isPending(): boolean;
  isRefunded(): boolean;
  toJSON(): Record<string, unknown>;
}

export interface RoeiaPayConfig {
  gateway?: string;
  mode?: 'sandbox' | 'live';
  mock?: boolean;
  paymob?: Record<string, string>;
  fawry?: Record<string, string>;
  moyasar?: Record<string, string>;
  hyperpay?: Record<string, string>;
  tap?: Record<string, string>;
  paytabs?: Record<string, string | number>;
  stripe?: Record<string, string>;
  myfatoorah?: Record<string, string>;
  checkout?: Record<string, string>;
}

export interface CreateOptions {
  order_id: string;
  description?: string;
  return_url?: string;
  callback_url?: string;
  customer?: { name?: string; email?: string; phone?: string; card_token?: string };
  payment_method?: string;
}

export declare class RoeiaPay {
  constructor(config?: RoeiaPayConfig);
  gatewayName(): string;
  isMock(): boolean;
  useGateway(name: string): this;
  create(amount: number, currency: string, options: CreateOptions): Promise<Payment>;
  verify(paymentId: string): Promise<Payment>;
  refund(paymentId: string, amount?: number): Promise<Payment>;
  verifyWebhook(payload: Record<string, unknown>, signature?: string | null): boolean;
}

export declare class RoeiaPayError extends Error {}
export declare const SUPPORTED_GATEWAYS: string[];
export declare const SUPPORTED_CURRENCIES: string[];
