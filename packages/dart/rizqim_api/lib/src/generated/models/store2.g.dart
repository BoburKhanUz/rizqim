// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store2 _$Store2FromJson(Map<String, dynamic> json) => Store2(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  legalName: json['legal_name'] as String?,
  taxNumber: json['tax_number'] as String?,
);

Map<String, dynamic> _$Store2ToJson(Store2 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'legal_name': instance.legalName,
  'tax_number': instance.taxNumber,
};
