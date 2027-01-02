// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data38.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data38 _$Data38FromJson(Map<String, dynamic> json) => Data38(
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data38ToJson(Data38 instance) => <String, dynamic>{
  'entries': instance.entries,
  'next_cursor': instance.nextCursor,
};
