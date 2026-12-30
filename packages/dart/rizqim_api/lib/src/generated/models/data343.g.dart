// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data343.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data343 _$Data343FromJson(Map<String, dynamic> json) => Data343(
  branchId: (json['branch_id'] as num).toInt(),
  changed: (json['changed'] as List<dynamic>)
      .map((e) => Changed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data343ToJson(Data343 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'changed': instance.changed,
};
