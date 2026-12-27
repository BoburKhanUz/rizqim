// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data27.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data27 _$Data27FromJson(Map<String, dynamic> json) => Data27(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items.fromJson(e as Map<String, dynamic>))
      .toList(),
  unreadCount: (json['unread_count'] as num).toInt(),
  pagination: Pagination.fromJson(json['pagination'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data27ToJson(Data27 instance) => <String, dynamic>{
  'items': instance.items,
  'unread_count': instance.unreadCount,
  'pagination': instance.pagination,
};
