// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals6 _$Totals6FromJson(Map<String, dynamic> json) => Totals6(
  received: json['received'] as String,
  refunded: json['refunded'] as String,
  bills: (json['bills'] as num).toInt(),
);

Map<String, dynamic> _$Totals6ToJson(Totals6 instance) => <String, dynamic>{
  'received': instance.received,
  'refunded': instance.refunded,
  'bills': instance.bills,
};
