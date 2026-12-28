// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data18 _$Data18FromJson(Map<String, dynamic> json) => Data18(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String?,
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data18ToJson(Data18 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'rev': instance.rev,
  'next_cursor': instance.nextCursor,
};
