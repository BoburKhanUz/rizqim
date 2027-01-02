// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data61.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data61 _$Data61FromJson(Map<String, dynamic> json) => Data61(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries3.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String?,
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data61ToJson(Data61 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'rev': instance.rev,
  'next_cursor': instance.nextCursor,
};
