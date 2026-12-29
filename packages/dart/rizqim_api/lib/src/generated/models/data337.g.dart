// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data337.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data337 _$Data337FromJson(Map<String, dynamic> json) => Data337(
  branchId: (json['branch_id'] as num).toInt(),
  changed: (json['changed'] as List<dynamic>)
      .map((e) => Changed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data337ToJson(Data337 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'changed': instance.changed,
};
