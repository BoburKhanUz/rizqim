// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'variants5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Variants5 _$Variants5FromJson(Map<String, dynamic> json) => Variants5(
  name: json['name'] as String?,
  unit: MenuImportUnit.fromJson(json['unit'] as String),
  price: (json['price'] as num?)?.toInt(),
  reason: json['reason'] == null
      ? null
      : MenuPriceDoubt.fromJson(json['reason'] as String),
  options: (json['options'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Variants5ToJson(Variants5 instance) => <String, dynamic>{
  'name': instance.name,
  'unit': instance.unit,
  'price': instance.price,
  'reason': instance.reason,
  'options': instance.options,
};
