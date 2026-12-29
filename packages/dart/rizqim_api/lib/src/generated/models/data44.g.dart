// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data44.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data44 _$Data44FromJson(Map<String, dynamic> json) => Data44(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data44ToJson(Data44 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'next_cursor': instance.nextCursor,
};
