// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store3 _$Store3FromJson(Map<String, dynamic> json) => Store3(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  legalName: json['legal_name'] as String?,
  taxNumber: json['tax_number'] as String?,
);

Map<String, dynamic> _$Store3ToJson(Store3 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'legal_name': instance.legalName,
  'tax_number': instance.taxNumber,
};
