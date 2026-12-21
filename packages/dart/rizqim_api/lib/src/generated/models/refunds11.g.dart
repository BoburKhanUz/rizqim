// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds11 _$Refunds11FromJson(Map<String, dynamic> json) => Refunds11(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  byMethod: (json['by_method'] as List<dynamic>)
      .map((e) => ByMethod11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Refunds11ToJson(Refunds11 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'by_method': instance.byMethod,
};
