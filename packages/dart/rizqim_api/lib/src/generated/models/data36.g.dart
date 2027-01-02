// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data36.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data36 _$Data36FromJson(Map<String, dynamic> json) => Data36(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String?,
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data36ToJson(Data36 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'rev': instance.rev,
  'next_cursor': instance.nextCursor,
};
