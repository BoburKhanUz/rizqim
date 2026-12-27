// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data39.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data39 _$Data39FromJson(Map<String, dynamic> json) => Data39(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items.fromJson(e as Map<String, dynamic>))
      .toList(),
  unreadCount: (json['unread_count'] as num).toInt(),
  pagination: Pagination.fromJson(json['pagination'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data39ToJson(Data39 instance) => <String, dynamic>{
  'items': instance.items,
  'unread_count': instance.unreadCount,
  'pagination': instance.pagination,
};
