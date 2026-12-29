import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_partner/src/features/orders/order_words.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/registry.dart';

void main() {
  final AppL10n uz = AppL10n(AppLanguage.uz, mergedTexts());
  final AppL10n ru = AppL10n(AppLanguage.ru, mergedTexts());

  test('times are Tashkent\'s, whatever zone the moment is written in', () {
    final DateTime at = DateTime.utc(2027, 1, 15, 20, 5);
    expect(clockWord(at), '01:05');
    expect(clockWord(at.toLocal()), '01:05');
    expect(tashkentDay(at), DateTime.utc(2027, 1, 16));
    expect(momentWord(at, at.add(const Duration(hours: 3))), '01:05');
    expect(momentWord(at, at.add(const Duration(days: 1))), '16.01 01:05');
    // No screen of the orders asks the phone what time it is or where it stands
    for (final String f in <String>[
      'orders',
      'order_detail',
      'cancel',
      'courier',
    ]) {
      for (final FileSystemEntity e in Directory(
        'lib/src/features/$f',
      ).listSync()) {
        final String source = File(e.path).readAsStringSync();
        expect(source, isNot(contains('DateTime.now(')), reason: e.path);
        expect(source, isNot(contains('.toLocal(')), reason: e.path);
      }
    }
  });

  test('spans never run backwards', () {
    expect(spanWord(uz, const Duration(seconds: -5)), '0 soniya');
    expect(spanWord(uz, const Duration(seconds: 59)), '59 soniya');
    expect(spanWord(uz, const Duration(minutes: 59, seconds: 59)), '59 daqiqa');
    expect(spanWord(ru, const Duration(minutes: 125)), '2 ч 5 мин');
  });

  test('a phone number is dialled only when it is whole', () {
    expect(telUri('+998 (90) 111-22-33'), Uri.parse('tel:+998901112233'));
    for (final String? bad in <String?>[
      null,
      '',
      '+998 90 *** ** 33',
      '+99890111••33',
      '12',
      '*100#',
      '+998901112233;ext=1',
    ]) {
      expect(telUri(bad), isNull, reason: '$bad');
    }
  });

  test("money: the server's string, only grouped; an odd one as it came", () {
    expect(moneyWord(uz, '85000.00').replaceAll('\u00a0', ' '), "85 000 so'm");
    expect(moneyWord(uz, null), '—');
    expect(moneyWord(uz, 'abc'), 'abc');
    expect(isSomeMoney('0.00'), isFalse);
    expect(isSomeMoney('0.50'), isTrue);
  });

  test('money that is still to come is awaited, not missing', () {
    PartnerOrder order(String method, String paid, [String status = 'new']) =>
        PartnerOrder.tryParse(<String, Object?>{
          'uuid': 'u',
          'status': status,
          'payment_method': method,
          'payment_status': paid,
        })!;
    for (final String m in <String>[
      'click',
      'payme',
      'uzum',
      'paynet',
      'paylov',
    ]) {
      expect(paymentStatusWord(uz, order(m, 'pending')), "To'lov kutilmoqda");
      expect(paymentStatusWord(ru, order(m, 'pending')), 'Ждём оплату');
      expect(
        paymentStatusWord(uz, order(m, 'pending', 'canceled')),
        "To'lanmagan",
      );
      expect(paymentStatusWord(uz, order(m, 'paid')), "To'langan");
    }
    expect(paymentStatusWord(uz, order('cash', 'pending')), "To'lanmagan");
  });

  test('a later pickup says for when, and waits from its kitchen time', () {
    PartnerOrder order(String status, {String? fired}) =>
        PartnerOrder.tryParse(<String, Object?>{
          'uuid': 'u',
          'status': status,
          'type': 'pickup',
          'payment_method': 'cash',
          'payment_status': 'pending',
          'created_at': '2026-12-29T07:00:00Z',
          'accepted_at': status == 'new' ? null : '2026-12-29T07:05:00Z',
          'pickup': <String, Object?>{
            'pickup_at': '2026-12-29T12:00:00Z',
            'kitchen_fire_at': '2026-12-29T11:30:00Z',
            'kitchen_fired_at': fired,
            'waiting': fired == null,
            'local_time': '29.12 17:00',
          },
        })!;
    final DateTime now = DateTime.utc(2026, 12, 29, 8);
    expect(laterPickupWords(uz, order('new'), now), <String>[
      'Keyinroq olib ketadi: 17:00',
      'Tayyorlashni boshlash vaqti: 16:30',
    ]);
    expect(
      laterPickupWords(ru, order('new'), DateTime.utc(2026, 12, 28, 8)).first,
      'Заберут позже: 29.12 17:00',
    );
    expect(laterPickupWords(uz, order('ready'), now), hasLength(1));
    expect(
      laterPickupWords(
        uz,
        order('accepted', fired: '2026-12-29T07:30:00Z'),
        now,
      ),
      hasLength(1),
    );
    expect(
      laterPickupTileWord(uz, order('new')),
      'Keyinroq olib ketadi: 29.12 17:00',
    );
    // Nobody accepted it yet: that is late as for any order
    expect(waitsSince(order('new')), DateTime.utc(2026, 12, 29, 7));
    expect(waitsSince(order('accepted')), DateTime.utc(2026, 12, 29, 11, 30));
  });

  test('a button says what to do, never a status', () {
    const List<String> steps = <String>[
      'preparing',
      'ready',
      'on_the_way',
      'delivered',
    ];
    List<String> of(AppLanguage l) {
      final AppL10n tr = AppL10n(l, mergedTexts());
      return <String>[
        for (final String s in steps) tr.t('orderDetail.step.$s'),
      ];
    }

    // An action noun in Uzbek (-sh), an infinitive in Russian, an imperative in English
    expect(of(AppLanguage.uz), everyElement(matches(RegExp(r'sh$'))));
    expect(
      of(AppLanguage.ru),
      everyElement(matches(RegExp(r'^[А-Я][а-я]+ть( |$)'))),
    );
    expect(
      of(AppLanguage.en),
      everyElement(matches(RegExp('^(Start|Mark|Hand) '))),
    );
  });

  test('a code this build does not know is shown, never thrown on', () {
    expect(
      statusWord(uz, 'packing', fallback: 'Qadoqlanmoqda'),
      'Qadoqlanmoqda',
    );
    expect(statusWord(uz, 'packing'), 'packing');
    expect(cancelReasonWord(ru, 'rain', label: 'Yomg\'ir'), 'Yomg\'ir');
  });

  test(
    "a refusal: known ones in the app's language, others in the server's words",
    () {
      expect(
        changeErrorText(
          ru,
          const PartnerException(
            failure: ApiFailure.refused,
            statusCode: 409,
            reason: PartnerRefusal.stale,
            data: <String, Object?>{
              'status': 'ready',
              'status_label': 'Tayyor',
            },
          ),
        ),
        'Заказ за это время изменился. Сейчас: «Готов».',
      );
      // The courier module of the store (docs/PHASE7_PLAN.md): the server's own explanation
      expect(
        changeErrorText(
          uz,
          const PartnerException(
            failure: ApiFailure.refused,
            statusCode: 409,
            reasonCode: 'not_ready',
            message:
                'Buyurtma hali tayyor emas: oshxona tugatgach olib keting.',
          ),
        ),
        'Buyurtma hali tayyor emas: oshxona tugatgach olib keting.',
      );
      expect(
        changeErrorText(uz, const PartnerException(failure: ApiFailure.server)),
        contains("noma'lum"),
      );
    },
  );
}
