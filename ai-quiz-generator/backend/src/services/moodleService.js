import axios from 'axios';
import { env } from '../config/env.js';

function createMoodleError(message, statusCode = 502) {
  const err = new Error(message);
  err.statusCode = statusCode;
  return err;
}

/**
 * Call a Moodle REST Web Service function exposed by local_cynaris_quizbridge.
 * Never exposes the Moodle token in error messages or logs.
 */
export async function callMoodleFunction(wsfunction, params = {}, config = {}, deps = {}) {
  const baseUrl = (config.baseUrl || env.moodleBaseUrl).trim().replace(/\/+$/, '');
  const token = (config.token || env.moodleWsToken).trim();
  const timeoutMs = config.timeoutMs || env.moodleRequestTimeoutMs;
  const httpPost = deps.httpPost ?? ((url, body, opts) => axios.post(url, body, opts));

  if (!baseUrl || !token) {
    throw createMoodleError('Moodle base URL or web service token is not configured.', 503);
  }

  const endpoint = `${baseUrl}/webservice/rest/server.php`;
  const form = new URLSearchParams();
  form.append('wstoken', token);
  form.append('wsfunction', wsfunction);
  form.append('moodlewsrestformat', 'json');

  const flattenParams = (obj, prefix = '') => {
    for (const [key, value] of Object.entries(obj)) {
      const fullKey = prefix ? `${prefix}[${key}]` : key;
      if (value === undefined || value === null) continue;
      if (Array.isArray(value)) {
        value.forEach((item, idx) => {
          if (typeof item === 'object' && item !== null) {
            flattenParams(item, `${fullKey}[${idx}]`);
          } else {
            form.append(`${fullKey}[${idx}]`, String(item));
          }
        });
      } else if (typeof value === 'object') {
        flattenParams(value, fullKey);
      } else if (typeof value === 'boolean') {
        form.append(fullKey, value ? '1' : '0');
      } else {
        form.append(fullKey, String(value));
      }
    }
  };
  flattenParams(params);

  let res;
  try {
    res = await httpPost(endpoint, form.toString(), {
      timeout: timeoutMs,
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    });
  } catch (err) {
    throw createMoodleError(`Failed to reach Moodle REST API (${err?.code || 'network_error'}).`, 502);
  }

  const data = res?.data;
  if (data && typeof data === 'object' && (data.exception || data.errorcode)) {
    const safeMsg = String(data.message || data.errorcode || 'Moodle API error').replaceAll(token, '[REDACTED]');
    const isAuthErr = /invalidtoken|accessexception|nopermissions/i.test(String(data.errorcode || data.exception));
    throw createMoodleError(`Moodle error: ${safeMsg}`, isAuthErr ? 403 : 400);
  }

  return data;
}

export function getMoodleCourses(config, deps) {
  return callMoodleFunction('local_cynaris_quizbridge_get_courses', {}, config, deps);
}

export function importQuestionsToMoodle({ courseid, categoryname, questions }, config, deps) {
  return callMoodleFunction(
    'local_cynaris_quizbridge_import_questions',
    { courseid, categoryname, questions },
    config,
    deps
  );
}

export function createMoodleQuiz(payload, config, deps) {
  return callMoodleFunction('local_cynaris_quizbridge_create_quiz', payload, config, deps);
}

export function getMoodleQuiz(quizid, config, deps) {
  return callMoodleFunction('local_cynaris_quizbridge_get_quiz', { quizid }, config, deps);
}
