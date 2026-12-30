// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store6 _$Store6FromJson(Map<String, dynamic> json) => Store6(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  legalName: json['legal_name'] as String?,
  taxNumber: json['tax_number'] as String?,
);

Map<String, dynamic> _$Store6ToJson(Store6 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'legal_name': instance.legalName,
  'tax_number': instance.taxNumber,
};
