// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds10 _$Refunds10FromJson(Map<String, dynamic> json) => Refunds10(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  byMethod: (json['by_method'] as List<dynamic>)
      .map((e) => ByMethod11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Refunds10ToJson(Refunds10 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'by_method': instance.byMethod,
};
