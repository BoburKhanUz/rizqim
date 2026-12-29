// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data335.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data335 _$Data335FromJson(Map<String, dynamic> json) => Data335(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data335ToJson(Data335 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
