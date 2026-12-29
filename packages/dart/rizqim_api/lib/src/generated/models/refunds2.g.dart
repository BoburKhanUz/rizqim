// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds2 _$Refunds2FromJson(Map<String, dynamic> json) => Refunds2(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  byMethod: (json['by_method'] as List<dynamic>)
      .map((e) => ByMethod3.fromJson(e as Map<String, dynamic>))
      .toList(),
  lateValue: LateValue.fromJson(json['late'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Refunds2ToJson(Refunds2 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'by_method': instance.byMethod,
  'late': instance.lateValue,
};
