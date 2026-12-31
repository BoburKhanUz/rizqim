// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data230.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data230 _$Data230FromJson(Map<String, dynamic> json) => Data230(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  createdAt: json['created_at'] as String,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos4.fromJson(e as Map<String, dynamic>))
      .toList(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items15.fromJson(e as Map<String, dynamic>))
      .toList(),
  result: json['result'] == null
      ? null
      : Result4.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data230ToJson(Data230 instance) => <String, dynamic>{
  'id': instance.id,
  'status': instance.status,
  'created_at': instance.createdAt,
  'photos': instance.photos,
  'items': instance.items,
  'result': instance.result,
};
