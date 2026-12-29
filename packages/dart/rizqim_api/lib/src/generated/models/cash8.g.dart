// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cash8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Cash8 _$Cash8FromJson(Map<String, dynamic> json) => Cash8(
  opening: json['opening'] as String,
  sales: json['sales'] as String,
  refunds: json['refunds'] as String,
  cashIn: json['cash_in'] as String,
  cashOut: json['cash_out'] as String,
  wages: json['wages'] as String,
  purchases: json['purchases'] as String,
  deposits: json['deposits'] as String,
  depositRefunds: json['deposit_refunds'] as String,
  repayments: json['repayments'] as String,
  tips: json['tips'] as String,
  tipPayouts: json['tip_payouts'] as String,
  vouchers: json['vouchers'] as String,
  banquets: json['banquets'] as String,
  banquetRefunds: json['banquet_refunds'] as String,
  expected: json['expected'] as String,
  openingCheck: json['opening_check'] == null
      ? null
      : OpeningCheck15.fromJson(json['opening_check'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Cash8ToJson(Cash8 instance) => <String, dynamic>{
  'opening': instance.opening,
  'sales': instance.sales,
  'refunds': instance.refunds,
  'cash_in': instance.cashIn,
  'cash_out': instance.cashOut,
  'wages': instance.wages,
  'purchases': instance.purchases,
  'deposits': instance.deposits,
  'deposit_refunds': instance.depositRefunds,
  'repayments': instance.repayments,
  'tips': instance.tips,
  'tip_payouts': instance.tipPayouts,
  'vouchers': instance.vouchers,
  'banquets': instance.banquets,
  'banquet_refunds': instance.banquetRefunds,
  'expected': instance.expected,
  'opening_check': instance.openingCheck,
};
