// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data330.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data330 _$Data330FromJson(Map<String, dynamic> json) => Data330(
  branchId: (json['branch_id'] as num).toInt(),
  changed: (json['changed'] as List<dynamic>)
      .map((e) => Changed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data330ToJson(Data330 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'changed': instance.changed,
};
