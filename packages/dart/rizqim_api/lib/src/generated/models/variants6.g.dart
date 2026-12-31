// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'variants6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Variants6 _$Variants6FromJson(Map<String, dynamic> json) => Variants6(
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

Map<String, dynamic> _$Variants6ToJson(Variants6 instance) => <String, dynamic>{
  'name': instance.name,
  'unit': instance.unit,
  'price': instance.price,
  'reason': instance.reason,
  'options': instance.options,
};
