// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data246.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data246 _$Data246FromJson(Map<String, dynamic> json) => Data246(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  createdAt: json['created_at'] as String,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos2.fromJson(e as Map<String, dynamic>))
      .toList(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items13.fromJson(e as Map<String, dynamic>))
      .toList(),
  result: json['result'] == null
      ? null
      : Result2.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data246ToJson(Data246 instance) => <String, dynamic>{
  'id': instance.id,
  'status': instance.status,
  'created_at': instance.createdAt,
  'photos': instance.photos,
  'items': instance.items,
  'result': instance.result,
};
