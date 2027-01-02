// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data79.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data79 _$Data79FromJson(Map<String, dynamic> json) => Data79(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries3.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String?,
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data79ToJson(Data79 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'rev': instance.rev,
  'next_cursor': instance.nextCursor,
};
