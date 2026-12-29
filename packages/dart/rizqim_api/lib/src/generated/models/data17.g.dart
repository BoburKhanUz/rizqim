// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data17 _$Data17FromJson(Map<String, dynamic> json) => Data17(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String?,
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data17ToJson(Data17 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'rev': instance.rev,
  'next_cursor': instance.nextCursor,
};
