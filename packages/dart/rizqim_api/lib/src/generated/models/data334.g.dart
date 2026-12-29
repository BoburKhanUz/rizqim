// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data334.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data334 _$Data334FromJson(Map<String, dynamic> json) => Data334(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data334ToJson(Data334 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
