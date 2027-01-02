// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data309.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data309 _$Data309FromJson(Map<String, dynamic> json) => Data309(
  changed: json['changed'] as String,
  brandId: (json['brand_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data309ToJson(Data309 instance) => <String, dynamic>{
  'changed': instance.changed,
  'brand_id': instance.brandId,
};
