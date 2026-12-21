export function errorHandler(err, req, res, _next) {
  const statusCode = err?.statusCode || (err?.name === 'ValidationError' ? 400 : 500);
  const message =
    statusCode >= 500 && process.env.NODE_ENV === 'production'
      ? 'An unexpected server error occurred.'
      : err?.message || 'An unexpected server error occurred.';

  if (statusCode >= 500) {
    console.error(`[ERROR] ${req.method} ${req.originalUrl} (${err?.requestId || 'no-req-id'}): ${err?.message}`);
  }

  res.status(statusCode).json({
    success: false,
    message,
    requestId: err?.requestId || undefined,
  });
}
