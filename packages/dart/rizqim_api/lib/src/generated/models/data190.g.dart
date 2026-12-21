// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data190.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data190 _$Data190FromJson(Map<String, dynamic> json) => Data190(
  changed: json['changed'] as String,
  brandId: (json['brand_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data190ToJson(Data190 instance) => <String, dynamic>{
  'changed': instance.changed,
  'brand_id': instance.brandId,
};
