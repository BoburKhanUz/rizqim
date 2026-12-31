// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'variants3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Variants3 _$Variants3FromJson(Map<String, dynamic> json) => Variants3(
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

Map<String, dynamic> _$Variants3ToJson(Variants3 instance) => <String, dynamic>{
  'name': instance.name,
  'unit': instance.unit,
  'price': instance.price,
  'reason': instance.reason,
  'options': instance.options,
};
