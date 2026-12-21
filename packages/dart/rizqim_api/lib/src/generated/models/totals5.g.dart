// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals5 _$Totals5FromJson(Map<String, dynamic> json) => Totals5(
  received: json['received'] as String,
  refunded: json['refunded'] as String,
  bills: (json['bills'] as num).toInt(),
);

Map<String, dynamic> _$Totals5ToJson(Totals5 instance) => <String, dynamic>{
  'received': instance.received,
  'refunded': instance.refunded,
  'bills': instance.bills,
};
