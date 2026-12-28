// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data338.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data338 _$Data338FromJson(Map<String, dynamic> json) => Data338(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data338ToJson(Data338 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
