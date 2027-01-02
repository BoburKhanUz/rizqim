// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data245.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data245 _$Data245FromJson(Map<String, dynamic> json) => Data245(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  createdAt: json['created_at'] as String,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos.fromJson(e as Map<String, dynamic>))
      .toList(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items12.fromJson(e as Map<String, dynamic>))
      .toList(),
  result: json['result'] == null
      ? null
      : Result.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data245ToJson(Data245 instance) => <String, dynamic>{
  'id': instance.id,
  'status': instance.status,
  'created_at': instance.createdAt,
  'photos': instance.photos,
  'items': instance.items,
  'result': instance.result,
};
