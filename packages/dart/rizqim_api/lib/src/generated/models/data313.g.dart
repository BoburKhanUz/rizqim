// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data313.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data313 _$Data313FromJson(Map<String, dynamic> json) => Data313(
  daysBefore: (json['days_before'] as num).toInt(),
  rulePercent: json['rule_percent'] as String,
  paid: json['paid'] as String,
  computedRetained: json['computed_retained'] as String,
  retained: json['retained'] as String,
  refund: json['refund'] as String,
  overridden: json['overridden'] as bool,
  cashRefund: json['cash_refund'] as String,
  transferRefund: json['transfer_refund'] as String,
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data313ToJson(Data313 instance) => <String, dynamic>{
  'days_before': instance.daysBefore,
  'rule_percent': instance.rulePercent,
  'paid': instance.paid,
  'computed_retained': instance.computedRetained,
  'retained': instance.retained,
  'refund': instance.refund,
  'overridden': instance.overridden,
  'cash_refund': instance.cashRefund,
  'transfer_refund': instance.transferRefund,
  'rows': instance.rows,
};
