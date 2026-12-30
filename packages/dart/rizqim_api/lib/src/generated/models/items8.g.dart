// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items8 _$Items8FromJson(Map<String, dynamic> json) => Items8(
  id: (json['id'] as num).toInt(),
  title: json['title'] as String,
  message: json['message'] as String,
  type: json['type'] as String,
  status: json['status'] as String,
  isRead: json['is_read'] as bool,
  readAt: json['read_at'] as String?,
  sentAt: json['sent_at'] as String,
);

Map<String, dynamic> _$Items8ToJson(Items8 instance) => <String, dynamic>{
  'id': instance.id,
  'title': instance.title,
  'message': instance.message,
  'type': instance.type,
  'status': instance.status,
  'is_read': instance.isRead,
  'read_at': instance.readAt,
  'sent_at': instance.sentAt,
};
