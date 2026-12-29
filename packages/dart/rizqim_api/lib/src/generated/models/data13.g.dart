// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data13 _$Data13FromJson(Map<String, dynamic> json) => Data13(
  storeId: (json['store_id'] as num).toInt(),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches.fromJson(e as Map<String, dynamic>))
      .toList(),
  generatedAt: json['generated_at'] as String?,
);

Map<String, dynamic> _$Data13ToJson(Data13 instance) => <String, dynamic>{
  'store_id': instance.storeId,
  'branches': instance.branches,
  'generated_at': instance.generatedAt,
};
