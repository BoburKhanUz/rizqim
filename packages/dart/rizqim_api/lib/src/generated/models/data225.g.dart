// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data225.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data225 _$Data225FromJson(Map<String, dynamic> json) => Data225(
  changed: json['changed'] as String,
  brandId: (json['brand_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data225ToJson(Data225 instance) => <String, dynamic>{
  'changed': instance.changed,
  'brand_id': instance.brandId,
};
