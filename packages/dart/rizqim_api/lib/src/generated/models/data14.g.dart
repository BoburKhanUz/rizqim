// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data14.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data14 _$Data14FromJson(Map<String, dynamic> json) => Data14(
  storeId: (json['store_id'] as num).toInt(),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches.fromJson(e as Map<String, dynamic>))
      .toList(),
  generatedAt: json['generated_at'] as String?,
);

Map<String, dynamic> _$Data14ToJson(Data14 instance) => <String, dynamic>{
  'store_id': instance.storeId,
  'branches': instance.branches,
  'generated_at': instance.generatedAt,
};
