// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data260.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data260 _$Data260FromJson(Map<String, dynamic> json) => Data260(
  changed: json['changed'] as String,
  brandId: (json['brand_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data260ToJson(Data260 instance) => <String, dynamic>{
  'changed': instance.changed,
  'brand_id': instance.brandId,
};
