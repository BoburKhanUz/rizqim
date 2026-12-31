// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data233.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data233 _$Data233FromJson(Map<String, dynamic> json) => Data233(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  createdAt: json['created_at'] as String,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos6.fromJson(e as Map<String, dynamic>))
      .toList(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items18.fromJson(e as Map<String, dynamic>))
      .toList(),
  result: json['result'] == null
      ? null
      : Result6.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data233ToJson(Data233 instance) => <String, dynamic>{
  'id': instance.id,
  'status': instance.status,
  'created_at': instance.createdAt,
  'photos': instance.photos,
  'items': instance.items,
  'result': instance.result,
};
