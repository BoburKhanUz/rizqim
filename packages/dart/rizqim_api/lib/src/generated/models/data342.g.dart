// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data342.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data342 _$Data342FromJson(Map<String, dynamic> json) => Data342(
  branchId: (json['branch_id'] as num).toInt(),
  changed: (json['changed'] as List<dynamic>)
      .map((e) => Changed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data342ToJson(Data342 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'changed': instance.changed,
};
