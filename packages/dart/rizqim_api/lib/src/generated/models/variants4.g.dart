// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'variants4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Variants4 _$Variants4FromJson(Map<String, dynamic> json) => Variants4(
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

Map<String, dynamic> _$Variants4ToJson(Variants4 instance) => <String, dynamic>{
  'name': instance.name,
  'unit': instance.unit,
  'price': instance.price,
  'reason': instance.reason,
  'options': instance.options,
};
