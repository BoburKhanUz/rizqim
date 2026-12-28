// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data250.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data250 _$Data250FromJson(Map<String, dynamic> json) => Data250(
  changed: json['changed'] as String,
  brandId: (json['brand_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data250ToJson(Data250 instance) => <String, dynamic>{
  'changed': instance.changed,
  'brand_id': instance.brandId,
};
