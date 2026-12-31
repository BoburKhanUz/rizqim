// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data229.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data229 _$Data229FromJson(Map<String, dynamic> json) => Data229(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  createdAt: json['created_at'] as String,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos3.fromJson(e as Map<String, dynamic>))
      .toList(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items14.fromJson(e as Map<String, dynamic>))
      .toList(),
  result: json['result'] == null
      ? null
      : Result3.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data229ToJson(Data229 instance) => <String, dynamic>{
  'id': instance.id,
  'status': instance.status,
  'created_at': instance.createdAt,
  'photos': instance.photos,
  'items': instance.items,
  'result': instance.result,
};
